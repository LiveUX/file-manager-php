<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Http;

final readonly class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $statusCode = 200,
        public string $body = '',
        public array $headers = [],
    ) {
    }

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $extraHeaders
     */
    public static function json(array $payload, int $statusCode = 200, array $extraHeaders = []): self
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new self(
            statusCode: $statusCode,
            body: is_string($encoded) ? $encoded : '{}',
            headers: array_merge([
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ], $extraHeaders),
        );
    }

    public function emit(): void
    {
        if (!headers_sent()) {
            http_response_code($this->statusCode);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }
        echo $this->body;
    }
}
