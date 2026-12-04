# LiveUX FileManager pour PHP 8.3+ Pur

Gestionnaire de fichiers PHP indépendant de tout framework, sans dépendance externe pour le disque local, avec passerelles optionnelles League Flysystem et PSR-7/14/16.

## Démarrage rapide

```php
require_once __DIR__ . '/autoload.php';

$fm = LiveUX\FileManager\FileManager::create(new LiveUX\FileManager\Config\FileManagerConfig(
    volumes: [new LiveUX\FileManager\Config\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],
));

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'fr']);
```

## Stockage Cloud (Flysystem optionnel)

```php
new VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));
```

## Intégration Framework (PSR-7)

```php
$bridge = new LiveUX\FileManager\Http\Psr7Bridge($fm);
$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);
```
