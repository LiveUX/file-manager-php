# Changelog

All notable changes to **LiveUX FileManager PHP** (`liveux/file-manager-php`) will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-04

### Added
- Framework-agnostic Pure PHP 8.3+ backend with zero external Composer dependencies for local disk storage.
- Optional PSR-7/14/15/16 adapters and `league/flysystem` bridge for AWS S3, Cloudflare R2, GCS, Supabase, MinIO, and SFTP.
- Full LiveUX HTTP Protocol support (all 15 endpoints, 20 actions, chunked uploads, HMAC share links, ZIP streaming/extraction, SVG XSS sanitization, symlink confinement).
- Built-in `renderHtml()` and `renderPickerHtml()` helpers with standalone `public/index.php` demo showcasing real `<form method="POST">` + `$_POST` submission.
- Embedded 12-language UI catalogs, 12-language docs, and 8/8 HTTP Conformance Suite pass.
