<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Security;

use Closure;
use LiveUX\FileManager\Http\Request;

final readonly class CallbackAuthorizer implements AuthorizerInterface
{
    /**
     * @param Closure(Request, string, string, string, string, ?string): bool $callback
     */
    public function __construct(private Closure $callback)
    {
    }

    public function isGranted(
        Request $request,
        string $action,
        string $profile,
        string $volume,
        string $path,
        ?string $targetPath = null,
    ): bool {
        return ($this->callback)($request, $action, $profile, $volume, $path, $targetPath) === true;
    }
}
