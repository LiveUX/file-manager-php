<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Security;

interface CsrfProviderInterface
{
    public function getToken(): string;

    public function isValid(string $submittedToken): bool;
}
