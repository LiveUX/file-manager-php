<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Security;

use LiveUX\FileManager\Exception\InvalidPathException;
use Normalizer;

final class PathNormalizer
{
    private const string CONTROL_RE = '/[\x00-\x1F\x7F\x{0080}-\x{009F}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2060}\x{2066}-\x{2069}\x{FEFF}\x{061C}]/u';
    private const string FULLWIDTH_DOT_RE = '/[\x{FF0E}\x{3002}\x{FF61}\x{FE52}\x{2024}]/u';
    private const string WINDOWS_RESERVED_RE = '/^(?:con|prn|aux|nul|com[1-9]|lpt[1-9]|conin\$|conout\$)(?:\.|$)/i';

    public static function normalize(string $rawPath): string
    {
        if (preg_match(self::CONTROL_RE, $rawPath) === 1) {
            throw new InvalidPathException('Path contains forbidden control characters.');
        }

        $normalized = trim(str_replace('\\', '/', $rawPath));
        $normalized = trim($normalized, '/');
        if ($normalized === '') {
            return '';
        }

        if (preg_match('/^[a-z]:/i', $normalized) === 1) {
            throw new InvalidPathException('Absolute drive paths are forbidden.');
        }

        $segments = explode('/', $normalized);
        $clean = [];
        foreach ($segments as $segment) {
            self::assertValidSegment($segment);
            $clean[] = $segment;
        }

        return implode('/', $clean);
    }

    public static function normalizeSegment(string $rawName): string
    {
        $trimmed = trim($rawName);
        if ($trimmed === '' || str_contains($trimmed, '/') || str_contains($trimmed, '\\')) {
            throw new InvalidPathException('Invalid file or folder name.');
        }

        return self::normalize($trimmed);
    }

    public static function parentPath(string $cleanPath): string
    {
        $pos = strrpos($cleanPath, '/');
        if ($pos === false) {
            return '';
        }

        return substr($cleanPath, 0, $pos);
    }

    public static function basenameUtf8(string $cleanPath): string
    {
        $pos = strrpos($cleanPath, '/');
        if ($pos === false) {
            return $cleanPath;
        }

        return substr($cleanPath, $pos + 1);
    }

    private static function assertValidSegment(string $segment): void
    {
        if ($segment === '' || $segment !== trim($segment)) {
            throw new InvalidPathException('Empty or whitespace-padded path segment.');
        }

        $folded = class_exists(Normalizer::class)
            ? (Normalizer::normalize($segment, Normalizer::FORM_KC) ?: $segment)
            : $segment;
        $folded = (string) preg_replace(self::FULLWIDTH_DOT_RE, '.', $folded);

        if (
            $folded === '.'
            || $folded === '..'
            || str_starts_with($folded, '.')
            || str_ends_with($folded, '.')
            || strtolower($folded) === '.trash'
            || preg_match(self::WINDOWS_RESERVED_RE, $folded) === 1
        ) {
            throw new InvalidPathException(sprintf('Forbidden path segment "%s".', $segment));
        }
    }
}
