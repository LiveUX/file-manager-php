# LiveUX FileManager لـ PHP 8.3+ الخالص

مدير ملفات PHP مستقل تماماً عن أطر العمل بدون أي تبعيات خارجية للتخزين المحلي، مع دعم اختياري لـ League Flysystem و PSR-7/14/16.

## البدء السريع

```php
require_once __DIR__ . '/autoload.php';

$fm = LiveUX\FileManager\FileManager::create(new LiveUX\FileManager\Config\FileManagerConfig(
    volumes: [new LiveUX\FileManager\Config\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],
));

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'ar']);
```

## التخزين السحابي (Flysystem اختياري)

```php
new VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));
```

## التكامل مع أطر العمل (PSR-7)

```php
$bridge = new LiveUX\FileManager\Http\Psr7Bridge($fm);
$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);
```
