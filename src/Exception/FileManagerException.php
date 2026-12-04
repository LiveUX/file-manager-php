<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Exception;

use RuntimeException;
use Throwable;

class FileManagerException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode = 422,
        public readonly string $errorCode = 'errors.action_failed',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
