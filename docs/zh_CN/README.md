# 纯 PHP 8.3+ LiveUX FileManager

不依赖任何框架的纯 PHP 文件管理器与 DAM：本地存储零外部依赖，可选 League Flysystem（S3/R2/GCS/SFTP）与 PSR-7/14/16 桥接。

## 快速开始

```php
require_once __DIR__ . '/autoload.php';

$fm = LiveUX\FileManager\FileManager::create(new LiveUX\FileManager\Config\FileManagerConfig(
    volumes: [new LiveUX\FileManager\Config\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],
));

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'zh_CN']);
```

## 云存储（可选 Flysystem）

```php
new VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));
```

## 框架集成（PSR-7）

```php
$bridge = new LiveUX\FileManager\Http\Psr7Bridge($fm);
$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);
```
