<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Exception;

use Throwable;

final class InvalidPathException extends FileManagerException
{
    public function __construct(
        string $message = 'Invalid path.',
        string $errorCode = 'errors.invalid_path',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 400, $errorCode, $previous);
    }
}
