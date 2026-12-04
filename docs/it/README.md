# LiveUX FileManager per PHP 8.3+ Puro

File Manager PHP indipendente da framework senza dipendenze esterne per disco locale, con supporto opzionale League Flysystem e PSR-7/14/16.

## Avvio rapido

```php
require_once __DIR__ . '/autoload.php';

$fm = LiveUX\FileManager\FileManager::create(new LiveUX\FileManager\Config\FileManagerConfig(
    volumes: [new LiveUX\FileManager\Config\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],
));

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'it']);
```

## Cloud Storage (Flysystem opzionale)

```php
new VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));
```

## Integrazione Framework (PSR-7)

```php
$bridge = new LiveUX\FileManager\Http\Psr7Bridge($fm);
$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);
```
