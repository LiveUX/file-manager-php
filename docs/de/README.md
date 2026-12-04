# LiveUX FileManager für Reines PHP 8.3+

Framework-unabhängiger PHP File Manager & DAM ohne externe Abhängigkeiten für lokalen Speicher, mit optionaler League Flysystem- und PSR-7/14/16-Unterstützung.

## Schnellstart

```php
require_once __DIR__ . '/autoload.php';

$fm = LiveUX\FileManager\FileManager::create(new LiveUX\FileManager\Config\FileManagerConfig(
    volumes: [new LiveUX\FileManager\Config\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],
));

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'de']);
```

## Cloud-Speicher (Optional Flysystem)

```php
new VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));
```

## Framework-Integration (PSR-7)

```php
$bridge = new LiveUX\FileManager\Http\Psr7Bridge($fm);
$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);
```
