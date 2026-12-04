# LiveUX FileManager voor Puur PHP 8.3+

Framework-onafhankelijke PHP File Manager & DAM zonder externe afhankelijkheden voor lokale opslag, met optionele League Flysystem- en PSR-7/14/16-bruggen.

## Snel aan de slag

```php
require_once __DIR__ . '/autoload.php';

$fm = LiveUX\FileManager\FileManager::create(new LiveUX\FileManager\Config\FileManagerConfig(
    volumes: [new LiveUX\FileManager\Config\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],
));

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'nl']);
```

## Cloudopslag (Optioneel Flysystem)

```php
new VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));
```

## Framework-integratie (PSR-7)

```php
$bridge = new LiveUX\FileManager\Http\Psr7Bridge($fm);
$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);
```
