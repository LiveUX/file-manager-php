<?php

declare(strict_types=1);

/**
 * Standalone Pure PHP 8.3+ Demo (Zero Symfony, Zero Laravel, Zero Composer required!).
 * Showcases both Inline FileManager AND real HTML <form method="POST"> with all 5 Picker variants + Multi-File Gallery.
 *
 * Run locally:
 *   php -S 127.0.0.1:8090 -t public public/index.php
 */

$vendorAutoload = dirname(__DIR__) . '/vendor/autoload.php';
require_once is_file($vendorAutoload) ? $vendorAutoload : dirname(__DIR__) . '/autoload.php';

use LiveUX\FileManager\Config\FileManagerConfig;
use LiveUX\FileManager\Config\VolumeConfig;
use LiveUX\FileManager\FileManager;
use LiveUX\FileManager\Security\NativeSessionCsrfProvider;

$storageRoot = getenv('LIVEUX_FM_STORAGE_ROOT') ?: (dirname(__DIR__) . '/storage/uploads');
$fixedCsrf = getenv('LIVEUX_FM_TEST_CSRF') ?: null;

// Seed a tiny welcome README & sample image if storage is brand new (non-test mode)
if ($fixedCsrf === null && !is_dir($storageRoot)) {
    mkdir($storageRoot, 0775, true);
    file_put_contents($storageRoot . '/welcome.md', "# LiveUX FileManager (Pure PHP 8.3+)\n\nZero Symfony, zero Laravel, zero Composer dependencies!\n");
}

$fm = FileManager::create(new FileManagerConfig(
    volumes: [
        new VolumeConfig(
            name: 'uploads',
            label: 'Media Library',
            root: $storageRoot,
            maxStorageBytes: 100 * 1024 * 1024,
        ),
    ],
    baseUrl: '/_liveux-file-manager',
    csrfRequired: true,
    csrfProvider: new NativeSessionCsrfProvider($fixedCsrf !== '' ? $fixedCsrf : null),
    defaultLocale: 'en',
));

$uriPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');

if (str_starts_with($uriPath, '/assets/') && is_file(__DIR__ . $uriPath)) {
    return false;
}

if (str_starts_with($uriPath, '/_liveux-file-manager')) {
    $fm->handleGlobals();
    exit;
}

$submitted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : null;
$valCover = is_string($submitted['cover'] ?? null) ? $submitted['cover'] : '';
$valBanner = is_string($submitted['banner'] ?? null) ? $submitted['banner'] : '';
$valHero = is_string($submitted['hero'] ?? null) ? $submitted['hero'] : '';
$valAvatar = is_string($submitted['avatar'] ?? null) ? $submitted['avatar'] : '';
$valDoc = is_string($submitted['doc'] ?? null) ? $submitted['doc'] : '';
$valGallery = [];
if (is_string($submitted['gallery'] ?? null)) {
    $decoded = json_decode($submitted['gallery'], true);
    if (is_array($decoded)) {
        $valGallery = array_values(array_map('strval', $decoded));
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LiveUX FileManager — Pure PHP 8.3+ Standalone Demo</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; }
        .wrap { max-width: 1320px; margin: 0 auto; padding: 24px 20px 60px; }
        .card { margin-top: 24px; padding: 20px; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 18px; }
        .field { padding: 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; }
        .field label { display: block; margin: 0 0 8px; font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: #475569; }
        .btn { padding: 8px 16px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; font-weight: 600; cursor: pointer; }
        .btn-primary { background: #2563eb; border-color: #2563eb; color: #fff; }
        pre { margin: 14px 0 0; padding: 12px; background: #0f172a; color: #e2e8f0; border-radius: 8px; overflow-x: auto; font-size: 0.8rem; }
    </style>
</head>
<body>
<div class="wrap">
    <h1 style="margin:0 0 6px;font-size:1.35rem;">LiveUX FileManager — Pure PHP 8.3+ (Zero Framework)</h1>
    <p style="margin:0 0 16px;color:#64748b;font-size:0.9rem;">No Symfony, no Laravel, no Twig, no Composer required for local disk storage. Upload files below or test the HTML <code>&lt;form&gt;</code> pickers.</p>

    <?= $fm->renderHtml(['theme' => 'tailwind', 'locale' => 'en', 'iconSet' => 'classic', 'height' => '600px']) ?>

    <section class="card">
        <h2 style="margin:0 0 6px;font-size:1.05rem;">Pure PHP HTML <code>&lt;form method="POST"&gt;</code> with All 5 Picker Variants + Multi-File Gallery</h2>
        <p style="margin:0 0 16px;color:#64748b;font-size:0.85rem;">Pick files from your Pure PHP backend and submit the form to inspect <code>$_POST</code>.</p>
        <form method="POST">
            <div class="grid">
                <div class="field"><label>Compact (Single)</label><?= $fm->renderPickerHtml(['name' => 'cover', 'variant' => 'compact', 'value' => $valCover]) ?></div>
                <div class="field"><label>Card (Single)</label><?= $fm->renderPickerHtml(['name' => 'banner', 'variant' => 'card', 'value' => $valBanner]) ?></div>
                <div class="field"><label>Dropzone (Single)</label><?= $fm->renderPickerHtml(['name' => 'hero', 'variant' => 'dropzone', 'value' => $valHero]) ?></div>
                <div class="field"><label>Avatar (Single)</label><?= $fm->renderPickerHtml(['name' => 'avatar', 'variant' => 'avatar', 'value' => $valAvatar]) ?></div>
                <div class="field"><label>Input Group (Single)</label><?= $fm->renderPickerHtml(['name' => 'doc', 'variant' => 'input', 'value' => $valDoc]) ?></div>
                <div class="field"><label>Multi-File Gallery (Reorderable)</label><?= $fm->renderPickerHtml(['name' => 'gallery', 'variant' => 'compact', 'multiple' => true, 'maxFiles' => 6, 'value' => $valGallery]) ?></div>
            </div>
            <div style="margin-top:16px;display:flex;gap:10px;">
                <button type="submit" class="btn btn-primary">Submit PHP Form ($_POST)</button>
                <a href="/" class="btn" style="text-decoration:none;color:inherit;">Reset</a>
            </div>
        </form>
        <?php if ($submitted !== null): ?>
            <pre><?= htmlspecialchars((string) json_encode($submitted, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></pre>
        <?php endif; ?>
    </section>
</div>
</body>
</html>
