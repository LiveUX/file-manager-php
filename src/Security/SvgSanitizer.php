<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Security;

final class SvgSanitizer
{
    public static function sanitize(string $svg): string
    {
        $cleaned = (string) preg_replace('/<\?xml[\s\S]*?\?>/i', '', $svg);
        $cleaned = (string) preg_replace('/<!DOCTYPE[\s\S]*?>/i', '', $cleaned);
        $cleaned = (string) preg_replace('/<script\b[\s\S]*?<\/script>/i', '', $cleaned);
        $cleaned = (string) preg_replace('/<foreignObject\b[\s\S]*?<\/foreignObject>/i', '', $cleaned);
        $cleaned = (string) preg_replace('/<(?:iframe|object|embed|applet|meta|link|base)\b[^>]*\/?>/i', '', $cleaned);
        $cleaned = (string) preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $cleaned);
        $cleaned = (string) preg_replace('/(?:href|xlink:href)\s*=\s*(?:"\s*(?:javascript|vbscript|https?:|data:(?!image\/(?:png|jpeg|jpg|gif|webp);base64,))[^"]*"|\'\s*(?:javascript|vbscript|https?:|data:(?!image\/(?:png|jpeg|jpg|gif|webp);base64,))[^\']*\')/i', '', $cleaned);

        return trim($cleaned);
    }
}
