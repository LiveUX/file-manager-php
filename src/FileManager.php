<?php

declare(strict_types=1);

namespace LiveUX\FileManager;

use LiveUX\FileManager\Config\FileManagerConfig;
use LiveUX\FileManager\Config\VolumeConfig;
use LiveUX\FileManager\Exception\AccessDeniedException;
use LiveUX\FileManager\Exception\FileManagerException;
use LiveUX\FileManager\Http\Request;
use LiveUX\FileManager\Http\Response;
use LiveUX\FileManager\I18n\CatalogLoader;
use LiveUX\FileManager\Security\CsrfProviderInterface;
use LiveUX\FileManager\Security\MimeHelper;
use LiveUX\FileManager\Security\PathNormalizer;
use LiveUX\FileManager\Security\SvgSanitizer;
use LiveUX\FileManager\Storage\LocalDiskStorageAdapter;
use LiveUX\FileManager\Storage\MetadataTrashStore;
use LiveUX\FileManager\Storage\StorageAdapterInterface;
use LiveUX\FileManager\Thumbnail\ThumbnailGenerator;
use Throwable;
use ZipArchive;

/**
 * Pure PHP 8.3+ framework-agnostic LiveUX FileManager.
 *
 * Implements the full LiveUX FileManager HTTP Protocol with zero external framework dependencies.
 */
final class FileManager
{
    private const int MAX_TEXT_PREVIEW_BYTES = 65536;
    private const string CHUNK_DIR = '.liveux-fm-chunks';

    private readonly CsrfProviderInterface $csrfProvider;
    private readonly CatalogLoader $catalogLoader;
    private readonly MetadataTrashStore $metaTrash;
    private readonly ThumbnailGenerator $thumbnailGenerator;
    private readonly string $shareSecret;

    /** @var array<string, StorageAdapterInterface> */
    private array $adapters = [];

    public function __construct(private readonly FileManagerConfig $config)
    {
        if ($this->config->volumes === []) {
            throw new FileManagerException('At least one VolumeConfig must be provided.', 500);
        }
        $this->csrfProvider = $this->config->resolveCsrfProvider();
        $this->catalogLoader = new CatalogLoader();
        $this->metaTrash = new MetadataTrashStore();
        $this->thumbnailGenerator = new ThumbnailGenerator();
        $this->shareSecret = $this->config->shareSecret !== ''
            ? $this->config->shareSecret
            : hash('sha256', __FILE__ . '|' . PHP_VERSION);
    }

    public static function create(FileManagerConfig $config): self
    {
        return new self($config);
    }

    public function getCsrfToken(): string
    {
        return $this->csrfProvider->getToken();
    }

    /**
     * Convenience entrypoint for plain PHP scripts (SAPI).
     */
    public function handleGlobals(): void
    {
        $response = $this->handle(Request::fromGlobals());
        $response->emit();
    }

    /**
     * Renders a ready-to-use Pure PHP HTML mount snippet (works with zero build tools).
     *
     * @param array<string, mixed> $options
     */
    public function renderHtml(array $options = []): string
    {
        $elementId = (string) ($options['id'] ?? 'liveux-fm-root');
        $assetPrefix = rtrim((string) ($options['assetPrefix'] ?? '/assets'), '/');
        $includeAssets = ($options['includeAssets'] ?? true) !== false;
        $configJson = json_encode(array_merge([
            'baseUrl' => $this->config->baseUrl,
            'csrfToken' => $this->getCsrfToken(),
            'volumes' => array_map(static fn (VolumeConfig $v): array => $v->toFrontendArray(), $this->config->volumes),
            'theme' => $options['theme'] ?? 'tailwind',
            'locale' => $options['locale'] ?? $this->config->defaultLocale,
            'iconSet' => $options['iconSet'] ?? 'classic',
            'height' => $options['height'] ?? '660px',
        ], is_array($options['clientOptions'] ?? null) ? $options['clientOptions'] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $safeId = htmlspecialchars($elementId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safePrefix = htmlspecialchars($assetPrefix, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $head = $includeAssets
            ? sprintf("<link rel=\"stylesheet\" href=\"%s/styles/liveux-file-manager.css\">\n<script src=\"%s/js/liveux-file-manager.global.js\"></script>\n", $safePrefix, $safePrefix)
            : '';

        return sprintf(
            "%s<div id=\"%s\"></div>\n<script>(function(){var cfg=%s;if(!window.__liveuxFmDialogHost){window.__liveuxFmDialogHost=LiveUXFM.createDialogHost({browserOptions:cfg});}window.__liveuxFmBrowser=LiveUXFM.createFileManager(document.getElementById(%s),cfg);})();</script>",
            $head,
            $safeId,
            $configJson,
            json_encode($elementId),
        );
    }

    /**
     * Renders a ready-to-use Pure PHP Form Picker widget (compact | card | dropzone | avatar | input, single or multiple).
     * Automatically ensures a singleton DialogHost is mounted so pickers work inside any HTML <form>.
     *
     * @param array<string, mixed> $options
     */
    public function renderPickerHtml(array $options = []): string
    {
        $containerId = (string) ($options['containerId'] ?? ('liveux-fm-picker-' . bin2hex(random_bytes(4))));
        $assetPrefix = rtrim((string) ($options['assetPrefix'] ?? '/assets'), '/');
        $includeAssets = ($options['includeAssets'] ?? false) === true;

        $browserCfgJson = json_encode([
            'baseUrl' => $this->config->baseUrl,
            'csrfToken' => $this->getCsrfToken(),
            'volumes' => array_map(static fn (VolumeConfig $v): array => $v->toFrontendArray(), $this->config->volumes),
            'theme' => $options['theme'] ?? 'tailwind',
            'locale' => $options['locale'] ?? $this->config->defaultLocale,
            'iconSet' => $options['iconSet'] ?? 'classic',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $pickerCfg = array_merge([
            'name' => $options['name'] ?? 'file',
            'variant' => $options['variant'] ?? 'compact',
            'theme' => $options['theme'] ?? 'tailwind',
            'locale' => $options['locale'] ?? $this->config->defaultLocale,
            'multiple' => !empty($options['multiple']),
            'thumbUrl' => rtrim($this->config->baseUrl, '/') . '/thumb',
        ], $options);
        unset($pickerCfg['containerId'], $pickerCfg['assetPrefix'], $pickerCfg['includeAssets']);

        $pickerCfgJson = json_encode($pickerCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $safeId = htmlspecialchars($containerId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safePrefix = htmlspecialchars($assetPrefix, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $head = $includeAssets
            ? sprintf("<link rel=\"stylesheet\" href=\"%s/styles/liveux-file-manager.css\">\n<script src=\"%s/js/liveux-file-manager.global.js\"></script>\n", $safePrefix, $safePrefix)
            : '';

        return sprintf(
            "%s<div id=\"%s\"></div>\n<script>(function(){if(!window.__liveuxFmDialogHost){window.__liveuxFmDialogHost=LiveUXFM.createDialogHost({browserOptions:%s});}window.__liveuxFmPickers=window.__liveuxFmPickers||[];window.__liveuxFmPickers.push(LiveUXFM.createFilePicker(document.getElementById(%s),%s));})();</script>",
            $head,
            $safeId,
            $browserCfgJson,
            json_encode($containerId),
            $pickerCfgJson,
        );
    }

    public function handle(Request $request): Response
    {
        $started = microtime(true);
        try {
            $subPath = $this->resolveSubPath($request->path);

            return match (true) {
                $request->method === 'GET' && $subPath === '/api/i18n' => $this->handleI18n($request),
                $request->method === 'GET' && $subPath === '/api/list' => $this->handleList($request, $started),
                $request->method === 'GET' && $subPath === '/api/tree' => $this->handleTree($request),
                $request->method === 'GET' && $subPath === '/api/trash' => $this->handleTrash($request),
                $request->method === 'GET' && $subPath === '/api/preview-text' => $this->handlePreviewText($request),
                $request->method === 'GET' && $subPath === '/download' => $this->handleDownload($request, false),
                $request->method === 'GET' && $subPath === '/thumb' => $this->handleDownload($request, true),
                $request->method === 'GET' && $subPath === '/share' => $this->handleShare($request),
                $request->method === 'POST' && $subPath === '/upload' => $this->handleUpload($request),
                $request->method === 'POST' && $subPath === '/image-edit' => $this->handleImageEdit($request),
                $request->method === 'POST' && $subPath === '/zip' => $this->handleZip($request),
                $request->method === 'POST' && $subPath === '/api/action' => $this->handleAction($request),
                default => Response::json(['ok' => false, 'error' => 'Not Found'], 404),
            };
        } catch (FileManagerException $e) {
            return Response::json(['ok' => false, 'error' => $e->getMessage(), 'code' => $e->errorCode], $e->statusCode);
        } catch (Throwable $e) {
            return Response::json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    private function resolveSubPath(string $requestPath): string
    {
        $base = rtrim($this->config->baseUrl, '/');
        $path = $requestPath;
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        $trimmed = rtrim($path, '/');

        return $trimmed === '' ? '/' : $trimmed;
    }

    private function resolveVolume(?string $name): VolumeConfig
    {
        if ($name === null || $name === '') {
            return $this->config->volumes[0];
        }
        foreach ($this->config->volumes as $volume) {
            if ($volume->name === $name) {
                return $volume;
            }
        }

        throw new FileManagerException(sprintf('Unknown volume "%s".', $name), 400, 'errors.invalid_volume');
    }

    private function adapterFor(VolumeConfig $volume): StorageAdapterInterface
    {
        if (isset($this->adapters[$volume->name])) {
            return $this->adapters[$volume->name];
        }
        $adapter = $volume->adapter ?? new LocalDiskStorageAdapter($volume->root);
        $this->adapters[$volume->name] = $adapter;

        return $adapter;
    }

    private function assertAuthorized(
        Request $request,
        string $action,
        string $profile,
        string $volume,
        string $path,
        ?string $targetPath = null,
    ): void {
        if ($this->config->authorizer === null) {
            return;
        }
        if (!$this->config->authorizer->isGranted($request, $action, $profile, $volume, $path, $targetPath)) {
            throw new AccessDeniedException();
        }
    }

    private function assertCsrf(Request $request, string $formToken = ''): void
    {
        if (!$this->config->csrfRequired) {
            return;
        }
        $submitted = $request->header('x-liveux-fm-csrf', '');
        if ($submitted === '') {
            $submitted = $formToken;
        }
        if (!$this->csrfProvider->isValid($submitted)) {
            throw new AccessDeniedException('Invalid or missing CSRF token.', 'errors.csrf_invalid');
        }
    }

    private function handleI18n(Request $request): Response
    {
        $locale = $this->catalogLoader->normalizeLocale($request->queryParam('locale', $this->config->defaultLocale));

        return Response::json([
            'ok' => true,
            'locale' => $locale,
            'messages' => $this->catalogLoader->load($locale),
        ]);
    }

    private function handleList(Request $request, float $started): Response
    {
        $profile = $request->queryParam('profile', 'default');
        $volume = $this->resolveVolume($request->queryParam('volume'));
        $cleanPath = PathNormalizer::normalize($request->queryParam('path'));
        $this->assertAuthorized($request, 'view', $profile, $volume->name, $cleanPath);

        $adapter = $this->adapterFor($volume);
        $meta = $this->metaTrash->readMetadata($adapter);
        $search = strtolower(trim($request->queryParam('search')));
        $recursive = $request->queryParam('recursive') === '1' && $search !== '';
        $typeFilter = $request->queryParam('type', 'all');
        $sortBy = $request->queryParam('sortBy', 'name');
        $sortDir = $request->queryParam('sortDir') === 'desc' ? 'desc' : 'asc';
        $page = max(1, (int) $request->queryParam('page', '1'));
        $perPage = min(500, max(1, (int) $request->queryParam('perPage', '24')));

        $rawEntries = $adapter->listDirectory($cleanPath, $recursive);
        $items = $this->formatAndFilterItems($rawEntries, $volume, $profile, $meta, $search, $typeFilter);
        $this->sortItems($items, $sortBy, $sortDir);

        $total = count($items);
        $wantsAll = $request->queryParam('all') === '1';
        $serverPaginated = !$wantsAll && !$recursive && $total > 500;
        $paged = $serverPaginated ? array_slice($items, ($page - 1) * $perPage, $perPage) : $items;

        $payload = [
            'ok' => true,
            'volume' => $volume->name,
            'volumeLabel' => $volume->label,
            'path' => $cleanPath,
            'fallbackApplied' => false,
            'recursive' => $recursive,
            'serverPaginated' => $serverPaginated,
            'filterApplied' => $serverPaginated,
            'breadcrumbs' => $this->buildBreadcrumbs($cleanPath),
            'items' => array_values($paged),
            'total' => $total,
            'page' => $serverPaginated ? $page : 1,
            'perPage' => $perPage,
            'totalPages' => max(1, (int) ceil($total / $perPage)),
            'fromCache' => false,
            'durationMs' => round((microtime(true) - $started) * 1000, 1),
            'quota' => $this->buildQuota($volume, $adapter),
        ];

        if ($request->queryParam('includeTree') === '1') {
            $payload['tree'] = $this->buildTreeNodes($adapter, $meta, '', true);
        }

        return Response::json($payload);
    }

    private function handleTree(Request $request): Response
    {
        $profile = $request->queryParam('profile', 'default');
        $volume = $this->resolveVolume($request->queryParam('volume'));
        $cleanPath = PathNormalizer::normalize($request->queryParam('path'));
        $this->assertAuthorized($request, 'view', $profile, $volume->name, $cleanPath);

        $adapter = $this->adapterFor($volume);
        $meta = $this->metaTrash->readMetadata($adapter);
        $full = $request->queryParam('full') === '1';

        return Response::json([
            'ok' => true,
            'volume' => $volume->name,
            'folders' => $this->buildTreeNodes($adapter, $meta, $full ? '' : $cleanPath, $full),
        ]);
    }

    private function handleTrash(Request $request): Response
    {
        $profile = $request->queryParam('profile', 'default');
        $volume = $this->resolveVolume($request->queryParam('volume'));
        $this->assertAuthorized($request, 'view', $profile, $volume->name, '');
        $adapter = $this->adapterFor($volume);

        $entries = array_map(static fn (array $e): array => [
            'id' => (string) ($e['id'] ?? ''),
            'name' => (string) ($e['name'] ?? ''),
            'originalPath' => (string) ($e['originalPath'] ?? ''),
            'isFolder' => (bool) ($e['isFolder'] ?? false),
            'size' => (int) ($e['size'] ?? 0),
            'deletedAt' => date('Y-m-d H:i', (int) ($e['deletedAt'] ?? time())),
            'deletedAtTs' => (int) ($e['deletedAt'] ?? time()),
        ], $this->metaTrash->readTrash($adapter));

        return Response::json([
            'ok' => true,
            'entries' => $entries,
            'quota' => $this->buildQuota($volume, $adapter),
        ]);
    }

    private function handlePreviewText(Request $request): Response
    {
        $profile = $request->queryParam('profile', 'default');
        $volume = $this->resolveVolume($request->queryParam('volume'));
        $cleanPath = PathNormalizer::normalize($request->queryParam('path'));
        if ($cleanPath === '') {
            throw new FileManagerException('Path is required.', 400);
        }
        $this->assertAuthorized($request, 'view', $profile, $volume->name, $cleanPath);

        $ext = MimeHelper::extension($cleanPath);
        if (!in_array($ext, MimeHelper::SAFE_TEXT_EXTENSIONS, true)) {
            throw new FileManagerException('Preview is not supported for this file type.', 422, 'errors.preview_unsupported');
        }
        $raw = $this->adapterFor($volume)->read($cleanPath);
        $size = strlen($raw);
        $truncated = $size > self::MAX_TEXT_PREVIEW_BYTES;

        return Response::json([
            'ok' => true,
            'content' => $truncated ? substr($raw, 0, self::MAX_TEXT_PREVIEW_BYTES) : $raw,
            'truncated' => $truncated,
            'size' => $size,
            'ext' => $ext,
        ]);
    }

    private function handleDownload(Request $request, bool $asThumbnail): Response
    {
        $profile = $request->queryParam('profile', 'default');
        $volume = $this->resolveVolume($request->queryParam('volume'));
        $cleanPath = PathNormalizer::normalize($request->queryParam('path'));
        if ($cleanPath === '') {
            throw new FileManagerException('Path is required.', 400);
        }
        $this->assertAuthorized($request, 'download', $profile, $volume->name, $cleanPath);

        $bytes = $this->adapterFor($volume)->read($cleanPath);
        $name = PathNormalizer::basenameUtf8($cleanPath);
        $ext = MimeHelper::extension($name);
        $mime = MimeHelper::guessMime($name, $bytes);

        if ($asThumbnail && MimeHelper::isImage($ext)) {
            $w = min(1200, max(32, (int) $request->queryParam('w', '320')));
            $h = min(1200, max(32, (int) $request->queryParam('h', '240')));
            $thumb = $this->thumbnailGenerator->generate($bytes, $ext, $w, $h);
            $bytes = $thumb['bytes'];
            if ($thumb['mime'] !== 'application/octet-stream') {
                $mime = $thumb['mime'];
            }
        }

        $inline = $asThumbnail || $request->queryParam('inline') === '1';
        $safeFilename = (string) preg_replace('/["\\\\\r\n]/', '_', $name);
        $headers = [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => sprintf('%s; filename="%s"', $inline ? 'inline' : 'attachment', $safeFilename),
            'Cache-Control' => $asThumbnail ? 'private, max-age=86400' : 'private, no-store',
        ];
        if ($inline) {
            $headers['Content-Security-Policy'] = 'sandbox';
        }

        return new Response(200, $bytes, $headers);
    }

    private function handleShare(Request $request): Response
    {
        $token = $request->queryParam('token');
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            throw new AccessDeniedException('Invalid share token.');
        }
        [$payloadB64, $sig] = $parts;
        $expected = $this->base64UrlEncode(hash_hmac('sha256', $payloadB64, $this->shareSecret, true));
        if (!hash_equals($expected, $sig)) {
            throw new AccessDeniedException('Invalid share signature.');
        }
        $decoded = json_decode($this->base64UrlDecode($payloadB64), true);
        if (!is_array($decoded) || time() > (int) ($decoded['exp'] ?? 0)) {
            throw new AccessDeniedException('Share link expired.');
        }

        $volume = $this->resolveVolume((string) ($decoded['v'] ?? ''));
        $cleanPath = PathNormalizer::normalize((string) ($decoded['p'] ?? ''));
        $bytes = $this->adapterFor($volume)->read($cleanPath);
        $name = PathNormalizer::basenameUtf8($cleanPath);
        $safeFilename = (string) preg_replace('/["\\\\\r\n]/', '_', $name);

        return new Response(200, $bytes, [
            'Content-Type' => MimeHelper::guessMime($name, $bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
            'Content-Disposition' => sprintf('%s; filename="%s"', !empty($decoded['i']) ? 'inline' : 'attachment', $safeFilename),
        ]);
    }

    private function handleUpload(Request $request): Response
    {
        $this->assertCsrf($request, (string) ($request->post['_token'] ?? ''));
        $profile = (string) ($request->post['profile'] ?? 'default');
        $volume = $this->resolveVolume((string) ($request->post['volume'] ?? ''));
        if ($volume->readOnly) {
            throw new AccessDeniedException('Volume is read-only.');
        }
        $dirPath = PathNormalizer::normalize((string) ($request->post['path'] ?? ''));
        $this->assertAuthorized($request, 'upload', $profile, $volume->name, $dirPath);

        $file = $request->files['file'] ?? null;
        if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || !is_file($file['tmp_name'])) {
            throw new FileManagerException('No uploaded file received.', 422, 'errors.upload_failed');
        }

        $originalName = PathNormalizer::normalizeSegment((string) ($request->post['originalName'] ?? ($file['name'] ?? 'upload.bin')));
        MimeHelper::assertSafeFilename($originalName, $this->config->uploadAllow, $this->config->uploadDeny);

        $rawBytes = file_get_contents($file['tmp_name']);
        if (!is_string($rawBytes)) {
            throw new FileManagerException('Failed to read uploaded file.', 500);
        }

        $adapter = $this->adapterFor($volume);
        $bytes = $this->assembleChunksIfNeeded($adapter, $request->post, $rawBytes);
        if ($bytes === null) {
            return Response::json(['ok' => true, 'completed' => false]);
        }

        if (strlen($bytes) > $this->config->uploadMaxSizeBytes) {
            throw new FileManagerException('Uploaded file exceeds max size.', 422, 'errors.file_too_large');
        }
        if (MimeHelper::extension($originalName) === 'svg') {
            $bytes = SvgSanitizer::sanitize($bytes);
        }

        $relDest = $dirPath === '' ? $originalName : $dirPath . '/' . $originalName;
        $adapter->write($relDest, $bytes);
        $now = time();
        $meta = $this->metaTrash->readMetadata($adapter);

        return Response::json([
            'ok' => true,
            'completed' => true,
            'file' => $this->serializeFile($volume, $profile, $relDest, $originalName, strlen($bytes), $now, $now, $meta),
            'quota' => $this->buildQuota($volume, $adapter),
        ]);
    }

    private function handleImageEdit(Request $request): Response
    {
        $this->assertCsrf($request, (string) ($request->post['_token'] ?? ''));
        $profile = (string) ($request->post['profile'] ?? 'default');
        $volume = $this->resolveVolume((string) ($request->post['volume'] ?? ''));
        if ($volume->readOnly) {
            throw new AccessDeniedException('Volume is read-only.');
        }
        $sourcePath = PathNormalizer::normalize((string) ($request->post['path'] ?? ''));
        $this->assertAuthorized($request, 'edit_image', $profile, $volume->name, $sourcePath);

        $file = $request->files['file'] ?? null;
        if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || !is_file($file['tmp_name'])) {
            throw new FileManagerException('Missing edited image file.', 422);
        }
        $bytes = file_get_contents($file['tmp_name']);
        if (!is_string($bytes) || strlen($bytes) > $this->config->uploadMaxSizeBytes) {
            throw new FileManagerException('Invalid or oversized edited image.', 422);
        }

        $mode = (string) ($request->post['mode'] ?? 'copy');
        $parent = PathNormalizer::parentPath($sourcePath);
        $targetName = $mode === 'overwrite'
            ? PathNormalizer::basenameUtf8($sourcePath)
            : PathNormalizer::normalizeSegment((string) ($request->post['outputName'] ?? ('edited_' . PathNormalizer::basenameUtf8($sourcePath))));
        MimeHelper::assertSafeFilename($targetName);
        $destRel = $parent === '' ? $targetName : $parent . '/' . $targetName;
        $this->adapterFor($volume)->write($destRel, $bytes);

        return Response::json(['ok' => true, 'path' => $destRel, 'message' => 'Image saved.']);
    }

    private function handleZip(Request $request): Response
    {
        $this->assertCsrf($request);
        if (!class_exists(ZipArchive::class)) {
            throw new FileManagerException('PHP ext-zip is required for ZIP downloads.', 422);
        }
        $payload = $request->jsonBody() ?? [];
        $profile = (string) ($payload['profile'] ?? 'default');
        $volume = $this->resolveVolume(is_string($payload['volume'] ?? null) ? $payload['volume'] : null);
        $paths = is_array($payload['paths'] ?? null) ? $payload['paths'] : [];
        if ($paths === []) {
            throw new FileManagerException('No paths selected.', 422);
        }

        $adapter = $this->adapterFor($volume);
        $tmpFile = tempnam(sys_get_temp_dir(), 'liveux_fm_zip_');
        if (!is_string($tmpFile)) {
            throw new FileManagerException('Unable to create temporary ZIP file.', 500);
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            unlink($tmpFile);
            throw new FileManagerException('Unable to open ZIP archive.', 500);
        }

        try {
            foreach ($paths as $raw) {
                $clean = PathNormalizer::normalize((string) $raw);
                $this->assertAuthorized($request, 'download', $profile, $volume->name, $clean);
                if ($adapter->isDirectory($clean)) {
                    foreach ($adapter->listDirectory($clean, true) as $child) {
                        if ($child['kind'] === 'file') {
                            $zip->addFromString($child['path'], $adapter->read($child['path']));
                        }
                    }
                } elseif ($adapter->exists($clean)) {
                    $zip->addFromString($clean, $adapter->read($clean));
                }
            }
            $zip->close();
            $bytes = file_get_contents($tmpFile);
        } finally {
            if (is_file($tmpFile)) {
                unlink($tmpFile);
            }
        }

        return new Response(200, is_string($bytes) ? $bytes : '', [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="archive.zip"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function handleAction(Request $request): Response
    {
        $this->assertCsrf($request);
        $payload = $request->jsonBody();
        if ($payload === null) {
            throw new FileManagerException('Invalid JSON payload.', 400, 'errors.invalid_json');
        }
        $action = is_string($payload['action'] ?? null) ? $payload['action'] : '';
        $profile = is_string($payload['profile'] ?? null) && $payload['profile'] !== '' ? $payload['profile'] : 'default';
        $volume = $this->resolveVolume(is_string($payload['volume'] ?? null) ? $payload['volume'] : null);
        $adapter = $this->adapterFor($volume);

        return match ($action) {
            'createFolder' => $this->actionCreateFolder($request, $volume, $adapter, $profile, $payload),
            'rename' => $this->actionRename($request, $volume, $adapter, $profile, $payload),
            'clone' => $this->actionClone($request, $volume, $adapter, $profile, $payload),
            'move', 'bulkMove' => $this->actionMoveOrCopy($request, $volume, $adapter, $profile, $payload, $action === 'bulkMove'),
            'delete' => $this->actionDelete($request, $volume, $adapter, $profile, $payload),
            'restoreTrash' => $this->actionTrashOp($request, $volume, $adapter, $profile, $payload, 'restore'),
            'purgeTrash' => $this->actionTrashOp($request, $volume, $adapter, $profile, $payload, 'purge'),
            'emptyTrash' => $this->actionTrashOp($request, $volume, $adapter, $profile, $payload, 'empty'),
            'saveMetadata', 'togglePin', 'saveFileMetadata' => $this->actionSaveMeta($request, $volume, $adapter, $profile, $payload, $action),
            'createShareLink' => $this->actionCreateShareLink($request, $volume, $profile, $payload),
            'quotaDetails' => $this->actionQuotaDetails($volume, $adapter),
            'clearCache', 'checkUsage', 'abortUpload' => Response::json(['ok' => true, 'usage' => [], 'message' => 'OK']),
            default => throw new FileManagerException(sprintf('Unknown action "%s".', $action), 422, 'errors.unknown_action'),
        };
    }

    /** @param array<string, mixed> $p */
    private function actionCreateFolder(Request $req, VolumeConfig $vol, StorageAdapterInterface $adapter, string $profile, array $p): Response
    {
        $this->assertWritable($vol);
        $parent = PathNormalizer::normalize((string) ($p['parentPath'] ?? ''));
        $name = PathNormalizer::normalizeSegment((string) ($p['name'] ?? ''));
        $rel = $parent === '' ? $name : $parent . '/' . $name;
        $this->assertAuthorized($req, 'create_folder', $profile, $vol->name, $parent, $rel);
        $adapter->createDirectory($rel);

        return Response::json(['ok' => true, 'path' => $rel, 'message' => sprintf('Folder created: %s', $name)]);
    }

    /** @param array<string, mixed> $p */
    private function actionRename(Request $req, VolumeConfig $vol, StorageAdapterInterface $adapter, string $profile, array $p): Response
    {
        $this->assertWritable($vol);
        $oldRel = PathNormalizer::normalize((string) ($p['path'] ?? ''));
        $newName = PathNormalizer::normalizeSegment((string) ($p['newName'] ?? ''));
        $parent = PathNormalizer::parentPath($oldRel);
        $newRel = $parent === '' ? $newName : $parent . '/' . $newName;
        $this->assertAuthorized($req, 'rename', $profile, $vol->name, $oldRel, $newRel);
        if (!$adapter->isDirectory($oldRel)) {
            MimeHelper::assertSafeFilename($newName, $this->config->uploadAllow, $this->config->uploadDeny);
        }
        $adapter->move($oldRel, $newRel);

        return Response::json(['ok' => true, 'path' => $newRel, 'message' => sprintf('Renamed to %s', $newName)]);
    }

    /** @param array<string, mixed> $p */
    private function actionClone(Request $req, VolumeConfig $vol, StorageAdapterInterface $adapter, string $profile, array $p): Response
    {
        $this->assertWritable($vol);
        $srcRel = PathNormalizer::normalize((string) ($p['path'] ?? ''));
        $newName = PathNormalizer::normalizeSegment((string) ($p['newName'] ?? ('copy_' . PathNormalizer::basenameUtf8($srcRel))));
        $parent = PathNormalizer::parentPath($srcRel);
        $dstRel = $parent === '' ? $newName : $parent . '/' . $newName;
        $this->assertAuthorized($req, 'clone', $profile, $vol->name, $srcRel, $dstRel);
        $adapter->copy($srcRel, $dstRel);

        return Response::json(['ok' => true, 'path' => $dstRel, 'message' => sprintf('Cloned to %s', $newName)]);
    }

    /** @param array<string, mixed> $p */
    private function actionMoveOrCopy(Request $req, VolumeConfig $vol, StorageAdapterInterface $adapter, string $profile, array $p, bool $bulk): Response
    {
        $this->assertWritable($vol);
        $copyMode = ($p['mode'] ?? '') === 'copy' || !empty($p['copy']);
        $targetDir = PathNormalizer::normalize((string) ($p['targetDir'] ?? ($p['targetPath'] ?? '')));
        $sources = $bulk && is_array($p['paths'] ?? null) ? $p['paths'] : [(string) ($p['path'] ?? '')];

        foreach ($sources as $raw) {
            $srcRel = PathNormalizer::normalize((string) $raw);
            $base = PathNormalizer::basenameUtf8($srcRel);
            $dstRel = $targetDir === '' ? $base : $targetDir . '/' . $base;
            if ($dstRel === $srcRel || str_starts_with($dstRel, $srcRel . '/')) {
                throw new FileManagerException('Cannot move a folder into itself.', 422);
            }
            $this->assertAuthorized($req, $copyMode ? 'copy' : 'move', $profile, $vol->name, $srcRel, $dstRel);
            if ($copyMode) {
                $adapter->copy($srcRel, $dstRel);
            } else {
                $adapter->move($srcRel, $dstRel);
            }
        }

        return Response::json(['ok' => true, 'message' => $copyMode ? 'Items copied.' : 'Items moved.']);
    }

    /** @param array<string, mixed> $p */
    private function actionDelete(Request $req, VolumeConfig $vol, StorageAdapterInterface $adapter, string $profile, array $p): Response
    {
        $this->assertWritable($vol);
        $rawPaths = is_array($p['paths'] ?? null) ? $p['paths'] : (is_string($p['path'] ?? null) ? [$p['path']] : []);
        foreach ($rawPaths as $raw) {
            $clean = PathNormalizer::normalize((string) $raw);
            $this->assertAuthorized($req, 'delete', $profile, $vol->name, $clean);
            if ($this->config->trashEnabled) {
                $this->metaTrash->moveToTrash($adapter, $clean);
            } else {
                $adapter->delete($clean);
            }
        }

        return Response::json(['ok' => true, 'message' => 'Deleted.', 'quota' => $this->buildQuota($vol, $adapter)]);
    }

    /** @param array<string, mixed> $p */
    private function actionTrashOp(Request $req, VolumeConfig $vol, StorageAdapterInterface $adapter, string $profile, array $p, string $op): Response
    {
        $this->assertWritable($vol);
        $id = (string) ($p['id'] ?? '');
        $this->assertAuthorized($req, $op === 'restore' ? 'trash_restore' : 'trash_purge', $profile, $vol->name, '');
        if ($op === 'restore') {
            $this->metaTrash->restoreTrash($adapter, $id);
        } elseif ($op === 'purge') {
            $this->metaTrash->purgeTrash($adapter, $id);
        } else {
            $this->metaTrash->emptyTrash($adapter);
        }

        return Response::json(['ok' => true, 'message' => 'OK']);
    }

    /** @param array<string, mixed> $p */
    private function actionSaveMeta(Request $req, VolumeConfig $vol, StorageAdapterInterface $adapter, string $profile, array $p, string $action): Response
    {
        $clean = PathNormalizer::normalize((string) ($p['path'] ?? ''));
        $this->assertAuthorized($req, 'edit_metadata', $profile, $vol->name, $clean);
        $meta = $this->metaTrash->readMetadata($adapter);
        if ($action === 'saveFileMetadata') {
            $rawFp = is_array($p['focalPoint'] ?? null) ? $p['focalPoint'] : null;
            $focalPoint = ($rawFp !== null && is_numeric($rawFp['x'] ?? null) && is_numeric($rawFp['y'] ?? null))
                ? ['x' => max(0.0, min(1.0, (float) $rawFp['x'])), 'y' => max(0.0, min(1.0, (float) $rawFp['y']))]
                : null;
            $meta['files'][$clean] = [
                'alt' => is_string($p['alt'] ?? null) ? $p['alt'] : null,
                'title' => is_string($p['title'] ?? null) ? $p['title'] : null,
                'caption' => is_string($p['caption'] ?? null) ? $p['caption'] : null,
                'tags' => is_array($p['tags'] ?? null) ? array_values(array_map('strval', $p['tags'])) : [],
                'focalPoint' => $focalPoint,
            ];
        } elseif ($action === 'togglePin') {
            $prev = $meta['folders'][$clean] ?? [];
            $meta['folders'][$clean] = array_merge($prev, ['pinned' => empty($prev['pinned'])]);
        } else {
            $prev = $meta['folders'][$clean] ?? [];
            $meta['folders'][$clean] = array_merge($prev, [
                'color' => is_string($p['color'] ?? null) && $p['color'] !== '' ? $p['color'] : null,
                'icon' => is_string($p['icon'] ?? null) && $p['icon'] !== '' ? $p['icon'] : null,
            ]);
        }
        $this->metaTrash->writeMetadata($adapter, $meta);

        return Response::json(['ok' => true, 'message' => 'Saved.']);
    }

    /** @param array<string, mixed> $p */
    private function actionCreateShareLink(Request $req, VolumeConfig $vol, string $profile, array $p): Response
    {
        $clean = PathNormalizer::normalize((string) ($p['path'] ?? ''));
        $this->assertAuthorized($req, 'share', $profile, $vol->name, $clean);
        $ttl = min(30 * 86400, max(60, (int) ($p['ttl'] ?? 86400)));
        $exp = time() + $ttl;
        $payloadB64 = $this->base64UrlEncode((string) json_encode(['v' => $vol->name, 'p' => $clean, 'exp' => $exp, 'i' => !empty($p['inline'])]));
        $sig = $this->base64UrlEncode(hash_hmac('sha256', $payloadB64, $this->shareSecret, true));

        return Response::json([
            'ok' => true,
            'url' => rtrim($this->config->baseUrl, '/') . '/share?token=' . $payloadB64 . '.' . $sig,
            'expiresAt' => gmdate('c', $exp),
        ]);
    }

    private function actionQuotaDetails(VolumeConfig $vol, StorageAdapterInterface $adapter): Response
    {
        $stats = $adapter->computeStats();

        return Response::json([
            'ok' => true,
            'quota' => $this->buildQuota($vol, $adapter),
            'fileCount' => $stats['files'],
            'folderCount' => $stats['folders'],
            'byType' => [],
            'topFolders' => [],
            'largestFiles' => [],
            'trashBytes' => 0,
            'trashFormatted' => '0 B',
        ]);
    }

    private function assertWritable(VolumeConfig $volume): void
    {
        if ($volume->readOnly) {
            throw new AccessDeniedException('Volume is read-only.');
        }
    }

    /**
     * @param array<string, mixed> $post
     */
    private function assembleChunksIfNeeded(StorageAdapterInterface $adapter, array $post, string $chunkBytes): ?string
    {
        if (!isset($post['chunkIndex'], $post['totalChunks'], $post['uploadId']) || !$adapter instanceof LocalDiskStorageAdapter) {
            return $chunkBytes;
        }
        $uploadId = (string) preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $post['uploadId']);
        $chunkIdx = (int) $post['chunkIndex'];
        $totalChunks = (int) $post['totalChunks'];
        $chunkDir = $adapter->resolveConfined(self::CHUNK_DIR . '/' . $uploadId, true);
        if (!is_dir($chunkDir)) {
            mkdir($chunkDir, 0775, true);
        }
        file_put_contents($chunkDir . DIRECTORY_SEPARATOR . $chunkIdx . '.part', $chunkBytes, LOCK_EX);
        if ($chunkIdx + 1 < $totalChunks) {
            return null;
        }

        $assembled = '';
        for ($i = 0; $i < $totalChunks; $i++) {
            $partFile = $chunkDir . DIRECTORY_SEPARATOR . $i . '.part';
            $part = is_file($partFile) ? (string) file_get_contents($partFile) : '';
            $assembled .= $part;
            if (is_file($partFile)) {
                unlink($partFile);
            }
        }
        @rmdir($chunkDir);

        return $assembled;
    }

    /**
     * @param list<array{kind: 'file'|'folder', name: string, path: string, size: int, lastModified: int, createdAt: int, itemCount?: int}> $entries
     * @param array{folders: array<string, array<string, mixed>>, files: array<string, array<string, mixed>>}                                 $meta
     * @return list<array<string, mixed>>
     */
    private function formatAndFilterItems(array $entries, VolumeConfig $vol, string $profile, array $meta, string $search, string $typeFilter): array
    {
        $items = [];
        foreach ($entries as $entry) {
            if ($search !== '' && !str_contains(strtolower($entry['name']), $search)) {
                continue;
            }
            if ($entry['kind'] === 'folder') {
                if ($typeFilter !== 'all' && $typeFilter !== 'folder') {
                    continue;
                }
                $fm = $meta['folders'][$entry['path']] ?? [];
                $items[] = [
                    'kind' => 'folder',
                    'name' => $entry['name'],
                    'path' => $entry['path'],
                    'color' => $fm['color'] ?? null,
                    'icon' => $fm['icon'] ?? null,
                    'pinned' => !empty($fm['pinned']),
                    'lastModified' => $entry['lastModified'],
                    'itemCount' => $entry['itemCount'] ?? null,
                ];
                continue;
            }

            $ext = MimeHelper::extension($entry['name']);
            $cat = MimeHelper::category($ext);
            if ($typeFilter !== 'all' && $typeFilter !== $cat) {
                continue;
            }
            $items[] = $this->serializeFile($vol, $profile, $entry['path'], $entry['name'], $entry['size'], $entry['lastModified'], $entry['createdAt'], $meta);
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function sortItems(array &$items, string $sortBy, string $sortDir): void
    {
        usort($items, static function (array $a, array $b) use ($sortBy, $sortDir): int {
            if ($a['kind'] !== $b['kind']) {
                return $a['kind'] === 'folder' ? -1 : 1;
            }
            $cmp = match ($sortBy) {
                'size' => ((int) ($a['size'] ?? 0)) <=> ((int) ($b['size'] ?? 0)),
                'date' => ((int) ($a['lastModified'] ?? 0)) <=> ((int) ($b['lastModified'] ?? 0)),
                'type' => strnatcasecmp((string) ($a['extension'] ?? ''), (string) ($b['extension'] ?? '')),
                default => strnatcasecmp((string) $a['name'], (string) $b['name']),
            };

            return $sortDir === 'desc' ? -$cmp : $cmp;
        });
    }

    /**
     * @param array{folders: array<string, array<string, mixed>>, files: array<string, array<string, mixed>>} $meta
     * @return array<string, mixed>
     */
    private function serializeFile(
        VolumeConfig $vol,
        string $profile,
        string $relPath,
        string $name,
        int $size,
        int $mtime,
        int $ctime,
        array $meta,
    ): array {
        $ext = MimeHelper::extension($name);
        $isImg = MimeHelper::isImage($ext);
        $base = rtrim($this->config->baseUrl, '/');
        $qs = 'profile=' . rawurlencode($profile) . '&volume=' . rawurlencode($vol->name) . '&path=' . rawurlencode($relPath);
        $downloadUrl = $base . '/download?' . $qs;
        $inlineUrl = $vol->urlPrefix !== null
            ? rtrim($vol->urlPrefix, '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $relPath)))
            : $downloadUrl . '&inline=1';

        return [
            'kind' => 'file',
            'name' => $name,
            'path' => $relPath,
            'size' => $size,
            'sizeFormatted' => MimeHelper::formatBytes($size),
            'extension' => $ext,
            'ext' => $ext,
            'mime' => MimeHelper::guessMime($name),
            'category' => MimeHelper::category($ext),
            'lastModified' => $mtime,
            'createdAt' => $ctime,
            'isImage' => $isImg,
            'url' => $inlineUrl,
            'downloadUrl' => $downloadUrl,
            'thumbUrl' => $isImg ? ($base . '/thumb?' . $qs . '&v=' . $mtime) : null,
            'meta' => $meta['files'][$relPath] ?? null,
        ];
    }

    /**
     * @param array{folders: array<string, array<string, mixed>>, files: array<string, array<string, mixed>>} $meta
     * @return list<array<string, mixed>>
     */
    private function buildTreeNodes(StorageAdapterInterface $adapter, array $meta, string $rootPath, bool $recursive): array
    {
        $nodes = [];
        foreach ($adapter->listDirectory($rootPath, $recursive) as $entry) {
            if ($entry['kind'] !== 'folder') {
                continue;
            }
            $fm = $meta['folders'][$entry['path']] ?? [];
            $nodes[] = [
                'name' => $entry['name'],
                'path' => $entry['path'],
                'parent' => PathNormalizer::parentPath($entry['path']),
                'color' => $fm['color'] ?? null,
                'icon' => $fm['icon'] ?? null,
                'pinned' => !empty($fm['pinned']),
                'itemCount' => $entry['itemCount'] ?? null,
            ];
        }

        return $nodes;
    }

    /**
     * @return list<array{label: string, path: string}>
     */
    private function buildBreadcrumbs(string $cleanPath): array
    {
        if ($cleanPath === '') {
            return [];
        }
        $out = [];
        $acc = '';
        foreach (explode('/', $cleanPath) as $part) {
            $acc = $acc === '' ? $part : $acc . '/' . $part;
            $out[] = ['label' => $part, 'path' => $acc];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildQuota(VolumeConfig $vol, StorageAdapterInterface $adapter): ?array
    {
        if ($vol->maxStorageBytes <= 0) {
            return null;
        }
        $stats = $adapter->computeStats();
        $used = $stats['bytes'];
        $remaining = max(0, $vol->maxStorageBytes - $used);
        $percent = min(100.0, round(($used / $vol->maxStorageBytes) * 100, 1));

        return [
            'enabled' => true,
            'usedBytes' => $used,
            'maxBytes' => $vol->maxStorageBytes,
            'remainingBytes' => $remaining,
            'percent' => $percent,
            'usedFormatted' => MimeHelper::formatBytes($used),
            'maxFormatted' => MimeHelper::formatBytes($vol->maxStorageBytes),
            'remainingFormatted' => MimeHelper::formatBytes($remaining),
        ];
    }

    private function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): string
    {
        $pad = strlen($encoded) % 4;
        if ($pad > 0) {
            $encoded .= str_repeat('=', 4 - $pad);
        }

        return (string) base64_decode(strtr($encoded, '-_', '+/'), true);
    }
}
