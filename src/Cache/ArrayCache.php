<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Cache;

final class ArrayCache implements CacheInterface
{
    /** @var array<string, array{value: mixed, expiresAt: int}> */
    private array $items = [];

    public function get(string $key, mixed $default = null): mixed
    {
        if (!isset($this->items[$key])) {
            return $default;
        }
        if ($this->items[$key]['expiresAt'] < time()) {
            unset($this->items[$key]);

            return $default;
        }

        return $this->items[$key]['value'];
    }

    public function set(string $key, mixed $value, int $ttlSeconds = 300): bool
    {
        $this->items[$key] = [
            'value' => $value,
            'expiresAt' => time() + max(1, $ttlSeconds),
        ];

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->items[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->items = [];

        return true;
    }
}
