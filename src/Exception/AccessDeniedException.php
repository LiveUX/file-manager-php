<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Exception;

use Throwable;

final class AccessDeniedException extends FileManagerException
{
    public function __construct(
        string $message = 'Access denied.',
        string $errorCode = 'errors.access_denied',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 403, $errorCode, $previous);
    }
}
