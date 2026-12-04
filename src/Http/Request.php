<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Http;

final readonly class Request
{
    /**
     * @param array<string, string>              $query
     * @param array<string, string>              $headers
     * @param array<string, mixed>               $post
     * @param array<string, array<string,mixed>> $files
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query = [],
        public array $headers = [],
        public string $rawBody = '',
        public array $post = [],
        public array $files = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $parsedPath = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');

        $headers = [];
        foreach ($_SERVER as $key => $val) {
            if (!is_string($val)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $val;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $headers[strtolower(str_replace('_', '-', $key))] = $val;
            }
        }

        $query = [];
        foreach ($_GET as $k => $v) {
            if (is_scalar($v)) {
                $query[(string) $k] = (string) $v;
            }
        }

        $rawBody = file_get_contents('php://input');

        return new self(
            method: $method,
            path: $parsedPath,
            query: $query,
            headers: $headers,
            rawBody: is_string($rawBody) ? $rawBody : '',
            post: $_POST,
            files: $_FILES,
        );
    }

    public function header(string $name, string $default = ''): string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function queryParam(string $name, string $default = ''): string
    {
        return $this->query[$name] ?? $default;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function jsonBody(): ?array
    {
        if (trim($this->rawBody) === '') {
            return null;
        }
        $decoded = json_decode($this->rawBody, true);

        return is_array($decoded) ? $decoded : null;
    }
}
