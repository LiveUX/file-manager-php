# Pure PHP 8.3+ 向け LiveUX FileManager

フレームワーク非依存・ローカルディスク外部依存ゼロの PHP ファイルマネージャー＆DAM。オプションで League Flysystem（S3/R2/GCS）と PSR-7/14/16 に対応。

## クイックスタート

```php
require_once __DIR__ . '/autoload.php';

$fm = LiveUX\FileManager\FileManager::create(new LiveUX\FileManager\Config\FileManagerConfig(
    volumes: [new LiveUX\FileManager\Config\VolumeConfig('uploads', 'Media Library', __DIR__ . '/uploads')],
));

echo $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'ja']);
```

## クラウドストレージ（任意 Flysystem）

```php
new VolumeConfig(name: 's3', label: 'Cloud S3', network: true, adapter: new FlysystemStorageAdapter($flysystemOperator));
```

## フレームワーク連携（PSR-7）

```php
$bridge = new LiveUX\FileManager\Http\Psr7Bridge($fm);
$psrResponse = $bridge->handle($psrRequest, $psr17ResponseFactory);
```
