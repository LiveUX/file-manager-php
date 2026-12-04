<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Storage;

use LiveUX\FileManager\Exception\FileManagerException;
use LiveUX\FileManager\Security\PathNormalizer;

/**
 * Manages per-volume JSON metadata (folder color/icon/pin, file alt/title/caption/tags/focal)
 * and Recycle Bin (.trash) persistence cleanly for LocalDiskStorageAdapter.
 */
final class MetadataTrashStore
{
    private const string META_FILE = '.liveux-fm-meta.json';
    private const string TRASH_DIR = '.trash';
    private const string TRASH_INDEX = '.trash/index.json';

    /**
     * @return array{folders: array<string, array<string, mixed>>, files: array<string, array<string, mixed>>}
     */
    public function readMetadata(StorageAdapterInterface $adapter): array
    {
        if (!$adapter instanceof LocalDiskStorageAdapter) {
            return ['folders' => [], 'files' => []];
        }
        $file = $adapter->resolveConfined(self::META_FILE, true);
        if (!is_file($file)) {
            return ['folders' => [], 'files' => []];
        }
        $raw = file_get_contents($file);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return ['folders' => [], 'files' => []];
        }

        return [
            'folders' => is_array($decoded['folders'] ?? null) ? $decoded['folders'] : [],
            'files' => is_array($decoded['files'] ?? null) ? $decoded['files'] : [],
        ];
    }

    /**
     * @param array{folders: array<string, array<string, mixed>>, files: array<string, array<string, mixed>>} $meta
     */
    public function writeMetadata(StorageAdapterInterface $adapter, array $meta): void
    {
        if (!$adapter instanceof LocalDiskStorageAdapter) {
            return;
        }
        $file = $adapter->resolveConfined(self::META_FILE, true);
        file_put_contents($file, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function readTrash(StorageAdapterInterface $adapter): array
    {
        if (!$adapter instanceof LocalDiskStorageAdapter) {
            return [];
        }
        $file = $adapter->resolveConfined(self::TRASH_INDEX, true);
        if (!is_file($file)) {
            return [];
        }
        $raw = file_get_contents($file);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    public function writeTrash(StorageAdapterInterface $adapter, array $entries): void
    {
        if (!$adapter instanceof LocalDiskStorageAdapter) {
            return;
        }
        $dir = $adapter->resolveConfined(self::TRASH_DIR, true);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $adapter->resolveConfined(self::TRASH_INDEX, true);
        file_put_contents($file, json_encode(array_values($entries), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    public function moveToTrash(StorageAdapterInterface $adapter, string $cleanPath): void
    {
        if (!$adapter instanceof LocalDiskStorageAdapter) {
            $adapter->delete($cleanPath);

            return;
        }
        $srcAbs = $adapter->resolveConfined($cleanPath);
        if (!file_exists($srcAbs)) {
            return;
        }
        $isDir = is_dir($srcAbs);
        $size = $isDir ? 0 : (int) (filesize($srcAbs) ?: 0);
        $id = bin2hex(random_bytes(8));
        $baseName = PathNormalizer::basenameUtf8($cleanPath);
        $storedName = $id . '_' . $baseName;
        $trashDir = $adapter->resolveConfined(self::TRASH_DIR, true);
        if (!is_dir($trashDir)) {
            mkdir($trashDir, 0775, true);
        }
        if (!rename($srcAbs, $trashDir . DIRECTORY_SEPARATOR . $storedName)) {
            throw new FileManagerException('Unable to move item to trash.', 500);
        }

        $entries = $this->readTrash($adapter);
        $entries[] = [
            'id' => $id,
            'name' => $baseName,
            'originalPath' => $cleanPath,
            'isFolder' => $isDir,
            'size' => $size,
            'deletedAt' => time(),
            'storedName' => $storedName,
        ];
        $this->writeTrash($adapter, $entries);
    }

    public function restoreTrash(StorageAdapterInterface $adapter, string $id): void
    {
        if (!$adapter instanceof LocalDiskStorageAdapter) {
            throw new FileManagerException('Trash restore requires local storage.', 422);
        }
        $entries = $this->readTrash($adapter);
        $foundIdx = $this->findTrashIndex($entries, $id);
        $entry = $entries[$foundIdx];
        $storedAbs = $adapter->resolveConfined(self::TRASH_DIR . '/' . (string) $entry['storedName'], true);
        $destAbs = $adapter->resolveConfined((string) $entry['originalPath']);
        $destDir = dirname($destAbs);
        if (!is_dir($destDir)) {
            mkdir($destDir, 0775, true);
        }
        if (file_exists($storedAbs)) {
            rename($storedAbs, $destAbs);
        }
        array_splice($entries, $foundIdx, 1);
        $this->writeTrash($adapter, $entries);
    }

    public function purgeTrash(StorageAdapterInterface $adapter, string $id): void
    {
        if (!$adapter instanceof LocalDiskStorageAdapter) {
            return;
        }
        $entries = $this->readTrash($adapter);
        $foundIdx = $this->findTrashIndex($entries, $id);
        $entry = $entries[$foundIdx];
        $storedAbs = $adapter->resolveConfined(self::TRASH_DIR . '/' . (string) $entry['storedName'], true);
        $this->removePath($storedAbs);
        array_splice($entries, $foundIdx, 1);
        $this->writeTrash($adapter, $entries);
    }

    public function emptyTrash(StorageAdapterInterface $adapter): void
    {
        if (!$adapter instanceof LocalDiskStorageAdapter) {
            return;
        }
        $trashDir = $adapter->resolveConfined(self::TRASH_DIR, true);
        $this->removePath($trashDir);
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    private function findTrashIndex(array $entries, string $id): int
    {
        foreach ($entries as $idx => $entry) {
            if (($entry['id'] ?? '') === $id) {
                return $idx;
            }
        }

        throw new FileManagerException('Trash entry not found.', 404);
    }

    private function removePath(string $target): void
    {
        if (!file_exists($target) && !is_link($target)) {
            return;
        }
        if (is_file($target) || is_link($target)) {
            unlink($target);

            return;
        }
        $entries = scandir($target);
        if (is_array($entries)) {
            foreach ($entries as $e) {
                if ($e === '.' || $e === '..') {
                    continue;
                }
                $this->removePath($target . DIRECTORY_SEPARATOR . $e);
            }
        }
        rmdir($target);
    }
}
