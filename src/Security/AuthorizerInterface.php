<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Security;

use LiveUX\FileManager\Http\Request;

interface AuthorizerInterface
{
    public function isGranted(
        Request $request,
        string $action,
        string $profile,
        string $volume,
        string $path,
        ?string $targetPath = null,
    ): bool;
}
