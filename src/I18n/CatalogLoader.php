<?php

declare(strict_types=1);

namespace LiveUX\FileManager\I18n;

final class CatalogLoader
{
    public const array SUPPORTED_LOCALES = ['ar', 'de', 'en', 'es', 'fr', 'it', 'ja', 'nl', 'pl', 'pt', 'tr', 'zh_CN'];

    /** @var array<string, array<string, string>> */
    private array $cache = [];

    private readonly string $catalogDir;

    public function __construct(?string $catalogDir = null)
    {
        $this->catalogDir = $catalogDir ?? dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'i18n';
    }

    public function normalizeLocale(?string $raw): string
    {
        $val = str_replace('-', '_', trim((string) ($raw ?? 'en')));
        if (in_array($val, self::SUPPORTED_LOCALES, true)) {
            return $val;
        }
        $lower = strtolower($val);
        if (str_starts_with($lower, 'zh')) {
            return 'zh_CN';
        }
        $base = explode('_', $lower)[0];
        if (in_array($base, self::SUPPORTED_LOCALES, true)) {
            return $base;
        }

        return 'en';
    }

    /**
     * @return array<string, string>
     */
    public function load(string $locale): array
    {
        $code = $this->normalizeLocale($locale);
        if (isset($this->cache[$code])) {
            return $this->cache[$code];
        }

        $english = $this->readFile('en');
        $target = $code === 'en' ? $english : array_merge($english, $this->readFile($code));
        $this->cache[$code] = $target;

        return $target;
    }

    /**
     * @return array<string, string>
     */
    private function readFile(string $code): array
    {
        $file = $this->catalogDir . DIRECTORY_SEPARATOR . $code . '.json';
        if (!is_file($file)) {
            return [];
        }
        $raw = file_get_contents($file);
        if (!is_string($raw)) {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
