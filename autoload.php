<?php

declare(strict_types=1);

/**
 * Zero-Composer standalone PSR-4 autoloader for LiveUX\FileManager.
 * Include this file directly when running without Composer:
 *   require_once __DIR__ . '/autoload.php';
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'LiveUX\\FileManager\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
