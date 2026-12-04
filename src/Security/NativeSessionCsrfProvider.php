<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Security;

final class NativeSessionCsrfProvider implements CsrfProviderInterface
{
    private const string SESSION_KEY = '_liveux_fm_csrf_token';

    public function __construct(private readonly ?string $fixedToken = null)
    {
    }

    public function getToken(): string
    {
        if ($this->fixedToken !== null && $this->fixedToken !== '') {
            return $this->fixedToken;
        }

        $this->ensureSessionStarted();
        $existing = $_SESSION[self::SESSION_KEY] ?? null;
        if (is_string($existing) && strlen($existing) >= 32) {
            return $existing;
        }

        $token = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = $token;

        return $token;
    }

    public function isValid(string $submittedToken): bool
    {
        if ($submittedToken === '') {
            return false;
        }

        return hash_equals($this->getToken(), $submittedToken);
    }

    private function ensureSessionStarted(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
    }
}
