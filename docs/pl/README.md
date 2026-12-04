# LiveUX FileManager dla Czystego PHP 8.3+

Niezależny od frameworków menedżer plików PHP bez zewnętrznych zależności dla dysku lokalnego, z opcjonalnym wsparciem League Flysystem oraz PSR-7/14/16.

## Szybki start

```php
require_once __DIR__ . '/autoload.php';

$fm = LiveUX\FileManager\FileManager::create(new LiveUX\FileManager\Config\FileManagerConfig(
    volumes: [new LiveUX\FileManager\Config\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],
));

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'pl']);
```

## Chmura (Opcjonalny Flysystem)

```php
new VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));
```

## Integracja z frameworkami (PSR-7)

```php
$bridge = new LiveUX\FileManager\Http\Psr7Bridge($fm);
$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);
```
