# LiveUX FileManager PHP

<p>
  <a href="https://github.com/LiveUX/file-manager-php/actions/workflows/ci.yml"><img src="https://github.com/LiveUX/file-manager-php/actions/workflows/ci.yml/badge.svg" alt="CI Status"></a>
  <a href="https://liveux.github.io/file-manager-playground/"><img src="https://img.shields.io/badge/Live_Demo-Try_in_Browser_(Zero_Backend)-0EA5E9?style=flat-square" alt="Live Demo"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-10B981?style=flat-square" alt="MIT License"></a>
</p>

**Zero-dependency, framework-agnostic Pure PHP 8.3+ File Manager & Digital Asset Manager (DAM)** — runs out-of-the-box with **no Symfony, no Laravel, no Twig, and even no Composer required** for local disk storage, while supporting optional **League Flysystem** (AWS S3, Cloudflare R2, Google Cloud Storage, Supabase, MinIO, SFTP) and **PSR-7 / PSR-14 / PSR-16** interoperability!

> **Interactive Live Demo (Zero Backend):** [https://liveux.github.io/file-manager-playground/](https://liveux.github.io/file-manager-playground/)

**Documentation (12 Languages):**
[English](docs/en/README.md) · [Türkçe](docs/tr/README.md) · [Français](docs/fr/README.md) · [Deutsch](docs/de/README.md) · [Español](docs/es/README.md) · [العربية](docs/ar/README.md) · [Italiano](docs/it/README.md) · [Português](docs/pt/README.md) · [Nederlands](docs/nl/README.md) · [Polski](docs/pl/README.md) · [日本語](docs/ja/README.md) · [简体中文](docs/zh_CN/README.md)

## Features

- **Zero External Dependencies for Local Storage:** Symlink-confined `LocalDiskStorageAdapter`, built-in SAPI `Request`/`Response`, `NativeSessionCsrfProvider`, `CallbackAuthorizer`, `SvgSanitizer`, GD WebP/JPEG `ThumbnailGenerator`, 12 JSON i18n catalogs.
- **Drop-in Cloud & Framework Bridges (Optional):**
  - `FlysystemStorageAdapter` for **AWS S3, Cloudflare R2, GCS, Supabase, Backblaze B2, MinIO, SFTP** (install `league/flysystem` only when needed).
  - `Psr7Bridge` for **Slim, Mezzio, Laravel, CodeIgniter 4, Spiral**.
- **Complete Modern Frontend Bundled:** 9 zero-dependency themes (`bootstrap5`, `tailwind`, `shadcn`, `flowbite`, `daisyui`, `tabler`, `preline`, `material`, `unstyled`), Dark Mode, 6 MIT SVG icon sets, 12 languages + Arabic RTL, inline `<canvas>` image editor, Recycle Bin, ZIP downloads, signed expiring Share Links.

## Quick Start (Pure PHP — 10 Lines)

```php
<?php
require_once __DIR__ . '/autoload.php'; // or vendor/autoload.php

use LiveUX\FileManager\Config\FileManagerConfig;
use LiveUX\FileManager\Config\VolumeConfig;
use LiveUX\FileManager\FileManager;

$fm = FileManager::create(new FileManagerConfig(
    volumes: [
        new VolumeConfig(name: 'uploads', label: 'Media Library', root: __DIR__ . '/uploads'),
    ],
    baseUrl: '/_liveux-file-manager',
));

if (str_starts_with($_SERVER['REQUEST_URI'], '/_liveux-file-manager')) {
    $fm->handleGlobals();
    exit;
}

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'tr', 'height' => '680px']);
```

### Run the Built-In Demo

```bash
php -S 127.0.0.1:8090 -t public
```

### Run Tests

```bash
php tests/run.php
```

## License

MIT — see [LICENSE](LICENSE).
