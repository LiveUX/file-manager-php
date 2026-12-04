# Saf PHP 8.3+ için LiveUX FileManager

Yerel disk için sıfır harici bağımlılıklı, framework-bağımsız PHP Dosya Yöneticisi ve DAM. S3/R2/GCS/SFTP için opsiyonel League Flysystem ve PSR-7/14/16 köprüleri içerir.

## Hızlı Başlangıç

```php
require_once __DIR__ . '/autoload.php';

$fm = LiveUX\FileManager\FileManager::create(new LiveUX\FileManager\Config\FileManagerConfig(
    volumes: [new LiveUX\FileManager\Config\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],
));

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'tr']);
```

## Bulut Depolama (Opsiyonel Flysystem)

```php
new VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));
```

## Framework Entegrasyonu (PSR-7)

```php
$bridge = new LiveUX\FileManager\Http\Psr7Bridge($fm);
$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);
```
