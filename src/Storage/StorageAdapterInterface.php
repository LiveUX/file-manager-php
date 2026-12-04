<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Storage;

interface StorageAdapterInterface
{
    /**
     * @return list<array{kind: 'file'|'folder', name: string, path: string, size: int, lastModified: int, createdAt: int, itemCount?: int}>
     */
    public function listDirectory(string $path, bool $recursive = false): array;

    public function exists(string $path): bool;

    public function isDirectory(string $path): bool;

    public function read(string $path): string;

    public function write(string $path, string $contents): void;

    public function createDirectory(string $path): void;

    public function move(string $source, string $destination): void;

    public function copy(string $source, string $destination): void;

    public function delete(string $path): void;

    public function fileSize(string $path): int;

    public function lastModified(string $path): int;

    /**
     * @return array{bytes: int, files: int, folders: int}
     */
    public function computeStats(): array;
}
