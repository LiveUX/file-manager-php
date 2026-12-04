<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Thumbnail;

/**
 * Zero-dependency GD thumbnail generator (outputs WebP when supported, otherwise JPEG).
 * Falls back gracefully to original image bytes when GD is absent or image is SVG.
 */
final class ThumbnailGenerator
{
    public function generate(string $rawBytes, string $extension, int $maxWidth = 320, int $maxHeight = 240): array
    {
        $ext = strtolower($extension);
        if ($ext === 'svg' || !function_exists('imagecreatefromstring')) {
            return ['bytes' => $rawBytes, 'mime' => $ext === 'svg' ? 'image/svg+xml' : 'application/octet-stream'];
        }

        $src = @imagecreatefromstring($rawBytes);
        if ($src === false) {
            return ['bytes' => $rawBytes, 'mime' => 'application/octet-stream'];
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        if ($origW <= 0 || $origH <= 0) {
            imagedestroy($src);

            return ['bytes' => $rawBytes, 'mime' => 'application/octet-stream'];
        }

        $ratio = min($maxWidth / $origW, $maxHeight / $origH, 1.0);
        $newW = max(1, (int) round($origW * $ratio));
        $newH = max(1, (int) round($origH * $ratio));

        $dst = imagecreatetruecolor($newW, $newH);
        if ($dst === false) {
            imagedestroy($src);

            return ['bytes' => $rawBytes, 'mime' => 'application/octet-stream'];
        }

        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

        ob_start();
        if (function_exists('imagewebp')) {
            imagewebp($dst, null, 82);
            $mime = 'image/webp';
        } else {
            imagejpeg($dst, null, 84);
            $mime = 'image/jpeg';
        }
        $out = (string) ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return ['bytes' => $out !== '' ? $out : $rawBytes, 'mime' => $mime];
    }
}
