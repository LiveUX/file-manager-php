# LiveUX FileManager for Pure PHP 8.3+

Framework-agnostic PHP File Manager & DAM with zero external dependencies for local disk storage, optional League Flysystem (S3, R2, GCS, SFTP), and PSR-7/14/16 bridges.

## Quick Start

```php
require_once __DIR__ . '/autoload.php';

$fm = LiveUX\FileManager\FileManager::create(new LiveUX\FileManager\Config\FileManagerConfig(
    volumes: [new LiveUX\FileManager\Config\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],
));

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'en']);
```

## Cloud Storage (Optional Flysystem)

```php
new VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));
```

## Framework Integration (PSR-7)

```php
$bridge = new LiveUX\FileManager\Http\Psr7Bridge($fm);
$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);
```
