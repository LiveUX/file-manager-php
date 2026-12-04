<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/autoload.php';

use LiveUX\FileManager\Config\FileManagerConfig;
use LiveUX\FileManager\Config\VolumeConfig;
use LiveUX\FileManager\Exception\InvalidPathException;
use LiveUX\FileManager\FileManager;
use LiveUX\FileManager\Http\Request;
use LiveUX\FileManager\I18n\CatalogLoader;
use LiveUX\FileManager\Security\CallbackAuthorizer;
use LiveUX\FileManager\Security\NativeSessionCsrfProvider;
use LiveUX\FileManager\Security\PathNormalizer;
use LiveUX\FileManager\Security\SvgSanitizer;

$passed = 0;
$failed = 0;

function check(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  PASS  {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  FAIL  {$name}: {$e->getMessage()}\n";
    }
}

function assertEq(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg !== '' ? $msg . ': ' : '') . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assertTrue(bool $cond, string $msg = 'Assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

echo "\nLiveUX Pure PHP FileManager Unit & Security Tests\n\n";

check('PathNormalizer blocks traversal, NUL bytes, hidden segments, and Windows reserved names', static function (): void {
    assertEq('photos/2026', PathNormalizer::normalize('/photos\\2026/'));
    foreach (['../secret', "a\0b", '.env', 'foo/.trash/x', 'CON.txt', 'dir/..'] as $bad) {
        $threw = false;
        try {
            PathNormalizer::normalize($bad);
        } catch (InvalidPathException) {
            $threw = true;
        }
        assertTrue($threw, "Expected InvalidPathException for {$bad}");
    }
});

check('SvgSanitizer strips scripts, event handlers, foreignObject, and javascript hrefs', static function (): void {
    $dirty = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>evil()</script><foreignObject><b>x</b></foreignObject><a href="javascript:alert(2)"><rect width="10" height="10"/></a></svg>';
    $clean = SvgSanitizer::sanitize($dirty);
    assertTrue(!str_contains($clean, '<script'));
    assertTrue(!str_contains($clean, 'onload='));
    assertTrue(!str_contains($clean, 'foreignObject'));
    assertTrue(!str_contains($clean, 'javascript:'));
    assertTrue(str_contains($clean, '<rect'));
});

check('CatalogLoader serves all 12 languages with >= 490 keys each', static function (): void {
    $loader = new CatalogLoader();
    foreach (CatalogLoader::SUPPORTED_LOCALES as $loc) {
        $cat = $loader->load($loc);
        assertTrue(count($cat) >= 490, "Locale {$loc} has too few keys: " . count($cat));
    }
});

check('FileManager enforces fail-closed AuthorizerInterface and CSRF protection', static function (): void {
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'liveux_php_test_' . bin2hex(random_bytes(4));
    mkdir($tmp, 0775, true);
    try {
        $csrf = 'fixed-secret-csrf-token-1234567890abcdef';
        $fm = FileManager::create(new FileManagerConfig(
            volumes: [new VolumeConfig(name: 'uploads', label: 'Uploads', root: $tmp)],
            csrfRequired: true,
            csrfProvider: new NativeSessionCsrfProvider($csrf),
            authorizer: new CallbackAuthorizer(static fn (Request $r, string $action): bool => $action !== 'delete'),
        ));

        // Missing CSRF -> 403
        $resNoCsrf = $fm->handle(new Request(
            method: 'POST',
            path: '/_liveux-file-manager/api/action',
            rawBody: (string) json_encode(['action' => 'createFolder', 'parentPath' => '', 'name' => 'demo']),
        ));
        assertEq(403, $resNoCsrf->statusCode);

        // Valid CSRF -> 200
        $resCreate = $fm->handle(new Request(
            method: 'POST',
            path: '/_liveux-file-manager/api/action',
            headers: ['x-liveux-fm-csrf' => $csrf],
            rawBody: (string) json_encode(['action' => 'createFolder', 'parentPath' => '', 'name' => 'demo']),
        ));
        assertEq(200, $resCreate->statusCode);

        // Authorizer denies delete -> 403
        $resDeny = $fm->handle(new Request(
            method: 'POST',
            path: '/_liveux-file-manager/api/action',
            headers: ['x-liveux-fm-csrf' => $csrf],
            rawBody: (string) json_encode(['action' => 'delete', 'paths' => ['demo']]),
        ));
        assertEq(403, $resDeny->statusCode);

        // renderHtml & renderPickerHtml generate valid mount snippets
        $html = $fm->renderHtml(['theme' => 'shadcn', 'locale' => 'tr']);
        assertTrue(str_contains($html, 'LiveUXFM.createFileManager'));
        assertTrue(str_contains($html, '"locale":"tr"'));

        $pickerHtml = $fm->renderPickerHtml(['name' => 'cover', 'variant' => 'card', 'multiple' => false]);
        assertTrue(str_contains($pickerHtml, 'LiveUXFM.createFilePicker'));
        assertTrue(str_contains($pickerHtml, '"variant":"card"'));
        assertTrue(str_contains($pickerHtml, '"thumbUrl":"/_liveux-file-manager/thumb"'));
    } finally {
        @rmdir($tmp . DIRECTORY_SEPARATOR . 'demo');
        @rmdir($tmp);
    }
});

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
