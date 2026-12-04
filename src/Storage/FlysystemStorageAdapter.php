<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Storage;

use LiveUX\FileManager\Exception\FileManagerException;
use LiveUX\FileManager\Security\PathNormalizer;

/**
 * Optional bridge for League Flysystem v3 (AWS S3, Cloudflare R2, Google Cloud Storage,
 * Supabase Storage, Backblaze B2, MinIO, SFTP, Azure Blob).
 *
 * Requires `league/flysystem` ONLY when instantiated.
 */
final readonly class FlysystemStorageAdapter implements StorageAdapterInterface
{
    /**
     * @param object $filesystem Instance of \League\Flysystem\FilesystemOperator
     */
    public function __construct(private object $filesystem)
    {
        if (!interface_exists('League\\Flysystem\\FilesystemOperator')) {
            throw new FileManagerException('Install league/flysystem (^3.0) to use FlysystemStorageAdapter.', 500);
        }
    }

    public function listDirectory(string $path, bool $recursive = false): array
    {
        $clean = PathNormalizer::normalize($path);
        $items = [];
        foreach ($this->filesystem->listContents($clean, $recursive) as $attr) {
            $itemPath = ltrim((string) $attr->path(), '/');
            $name = PathNormalizer::basenameUtf8($itemPath);
            if ($name === '' || str_starts_with($name, '.')) {
                continue;
            }
            $mtime = $attr->lastModified() ?? time();
            if ($attr->isDir()) {
                $items[] = [
                    'kind' => 'folder',
                    'name' => $name,
                    'path' => $itemPath,
                    'size' => 0,
                    'lastModified' => $mtime,
                    'createdAt' => $mtime,
                ];
            } else {
                $items[] = [
                    'kind' => 'file',
                    'name' => $name,
                    'path' => $itemPath,
                    'size' => (int) ($attr->fileSize() ?? 0),
                    'lastModified' => $mtime,
                    'createdAt' => $mtime,
                ];
            }
        }

        return $items;
    }

    public function exists(string $path): bool
    {
        return (bool) $this->filesystem->has(PathNormalizer::normalize($path));
    }

    public function isDirectory(string $path): bool
    {
        return (bool) $this->filesystem->directoryExists(PathNormalizer::normalize($path));
    }

    public function read(string $path): string
    {
        return (string) $this->filesystem->read(PathNormalizer::normalize($path));
    }

    public function write(string $path, string $contents): void
    {
        $this->filesystem->write(PathNormalizer::normalize($path), $contents);
    }

    public function createDirectory(string $path): void
    {
        $this->filesystem->createDirectory(PathNormalizer::normalize($path));
    }

    public function move(string $source, string $destination): void
    {
        $this->filesystem->move(PathNormalizer::normalize($source), PathNormalizer::normalize($destination));
    }

    public function copy(string $source, string $destination): void
    {
        $this->filesystem->copy(PathNormalizer::normalize($source), PathNormalizer::normalize($destination));
    }

    public function delete(string $path): void
    {
        $clean = PathNormalizer::normalize($path);
        if ($this->isDirectory($clean)) {
            $this->filesystem->deleteDirectory($clean);
        } else {
            $this->filesystem->delete($clean);
        }
    }

    public function fileSize(string $path): int
    {
        return (int) $this->filesystem->fileSize(PathNormalizer::normalize($path));
    }

    public function lastModified(string $path): int
    {
        return (int) $this->filesystem->lastModified(PathNormalizer::normalize($path));
    }

    public function computeStats(): array
    {
        $bytes = 0;
        $files = 0;
        $folders = 0;
        foreach ($this->listDirectory('', true) as $item) {
            if ($item['kind'] === 'folder') {
                $folders++;
            } else {
                $files++;
                $bytes += $item['size'];
            }
        }

        return ['bytes' => $bytes, 'files' => $files, 'folders' => $folders];
    }
}
