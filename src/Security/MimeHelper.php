<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Security;

use LiveUX\FileManager\Exception\FileManagerException;

final class MimeHelper
{
    private const array DANGEROUS_EXTENSIONS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
        'exe', 'bat', 'cmd', 'com', 'msi', 'dll', 'sh', 'bash', 'zsh', 'ps1',
        'jsp', 'jspx', 'asp', 'aspx', 'cgi', 'pl', 'py', 'rb', 'htaccess', 'htpasswd',
    ];

    public const array IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'bmp', 'ico'];
    public const array VIDEO_EXTENSIONS = ['mp4', 'webm', 'ogv', 'mov', 'avi', 'mkv', 'm4v'];
    public const array AUDIO_EXTENSIONS = ['mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac'];
    public const array DOC_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'rtf', 'txt', 'md', 'csv'];
    public const array SAFE_TEXT_EXTENSIONS = ['txt', 'md', 'markdown', 'json', 'yaml', 'yml', 'csv', 'css', 'scss', 'ts', 'sql', 'log', 'toml'];

    private const array MIME_MAP = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'svg' => 'image/svg+xml',
        'bmp' => 'image/bmp',
        'ico' => 'image/x-icon',
        'pdf' => 'application/pdf',
        'txt' => 'text/plain; charset=utf-8',
        'md' => 'text/markdown; charset=utf-8',
        'markdown' => 'text/markdown; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'yaml' => 'text/yaml; charset=utf-8',
        'yml' => 'text/yaml; charset=utf-8',
        'csv' => 'text/csv; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'scss' => 'text/x-scss; charset=utf-8',
        'ts' => 'text/typescript; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'sql' => 'text/plain; charset=utf-8',
        'log' => 'text/plain; charset=utf-8',
        'toml' => 'text/plain; charset=utf-8',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'zip' => 'application/zip',
    ];

    public static function extension(string $filename): string
    {
        $pos = strrpos($filename, '.');
        if ($pos === false || $pos === 0 || $pos === strlen($filename) - 1) {
            return '';
        }

        return strtolower(substr($filename, $pos + 1));
    }

    /**
     * @param list<string> $allow
     * @param list<string> $deny
     */
    public static function assertSafeFilename(string $filename, array $allow = [], array $deny = []): void
    {
        $clean = PathNormalizer::normalizeSegment($filename);
        $ext = self::extension($clean);

        if ($ext !== '' && in_array($ext, self::DANGEROUS_EXTENSIONS, true)) {
            throw new FileManagerException(sprintf('File extension ".%s" is forbidden.', $ext), 422, 'errors.file_type_denied');
        }

        $normDeny = array_map(static fn (string $e): string => ltrim(strtolower($e), '.'), $deny);
        if ($ext !== '' && $normDeny !== [] && in_array($ext, $normDeny, true)) {
            throw new FileManagerException(sprintf('File extension ".%s" is denied.', $ext), 422, 'errors.file_type_denied');
        }

        $normAllow = array_map(static fn (string $e): string => ltrim(strtolower($e), '.'), $allow);
        if ($ext !== '' && $normAllow !== [] && !in_array($ext, $normAllow, true)) {
            throw new FileManagerException(sprintf('File extension ".%s" is not allowed.', $ext), 422, 'errors.file_type_denied');
        }
    }

    public static function isImage(string $ext): bool
    {
        return in_array($ext, self::IMAGE_EXTENSIONS, true);
    }

    public static function category(string $ext): string
    {
        if (in_array($ext, self::IMAGE_EXTENSIONS, true)) {
            return 'image';
        }
        if (in_array($ext, self::VIDEO_EXTENSIONS, true)) {
            return 'video';
        }
        if (in_array($ext, self::AUDIO_EXTENSIONS, true)) {
            return 'audio';
        }
        if (in_array($ext, self::DOC_EXTENSIONS, true)) {
            return 'doc';
        }

        return 'other';
    }

    public static function guessMime(string $filename, ?string $bytes = null): string
    {
        $ext = self::extension($filename);
        if (isset(self::MIME_MAP[$ext])) {
            return self::MIME_MAP[$ext];
        }

        if ($bytes !== null && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = finfo_buffer($finfo, $bytes);
                if (is_string($detected) && $detected !== '') {
                    return $detected;
                }
            }
        }

        return 'application/octet-stream';
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1_048_576) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        if ($bytes < 1_073_741_824) {
            return number_format($bytes / 1_048_576, 1) . ' MB';
        }

        return number_format($bytes / 1_073_741_824, 2) . ' GB';
    }
}
