<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Storage;

use FilesystemIterator;
use LiveUX\FileManager\Exception\FileManagerException;
use LiveUX\FileManager\Exception\InvalidPathException;
use LiveUX\FileManager\Security\PathNormalizer;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Zero-dependency local filesystem adapter with strict realpath symlink confinement.
 */
final class LocalDiskStorageAdapter implements StorageAdapterInterface
{
    private readonly string $rootReal;

    public function __construct(string $rootPath)
    {
        if (!is_dir($rootPath) && !mkdir($rootPath, 0775, true) && !is_dir($rootPath)) {
            throw new FileManagerException(sprintf('Unable to create storage root "%s".', $rootPath), 500);
        }
        $real = realpath($rootPath);
        if (!is_string($real)) {
            throw new FileManagerException(sprintf('Unable to resolve storage root "%s".', $rootPath), 500);
        }
        $this->rootReal = rtrim($real, '/\\');
    }

    public function getRootPath(): string
    {
        return $this->rootReal;
    }

    public function resolveConfined(string $relativePath, bool $allowHiddenInternal = false): string
    {
        $clean = $allowHiddenInternal ? trim(str_replace('\\', '/', $relativePath), '/') : PathNormalizer::normalize($relativePath);
        $target = $clean === '' ? $this->rootReal : $this->rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);

        $probe = $target;
        while (true) {
            if (file_exists($probe) || is_link($probe)) {
                $realProbe = realpath($probe);
                if (!is_string($realProbe) || !$this->isInsideRoot($realProbe)) {
                    throw new InvalidPathException('Path escapes configured storage root.');
                }
                break;
            }
            $parent = dirname($probe);
            if ($parent === $probe) {
                break;
            }
            $probe = $parent;
        }

        return $target;
    }

    public function listDirectory(string $path, bool $recursive = false): array
    {
        $clean = PathNormalizer::normalize($path);
        $absDir = $this->resolveConfined($clean);
        if (!is_dir($absDir)) {
            return [];
        }

        $items = [];
        $this->collectEntries($absDir, $clean, $recursive, 0, $items);

        return $items;
    }

    public function exists(string $path): bool
    {
        return file_exists($this->resolveConfined($path));
    }

    public function isDirectory(string $path): bool
    {
        return is_dir($this->resolveConfined($path));
    }

    public function read(string $path): string
    {
        $abs = $this->resolveConfined($path);
        if (!is_file($abs)) {
            throw new FileManagerException('File not found.', 404);
        }
        $data = file_get_contents($abs);
        if (!is_string($data)) {
            throw new FileManagerException('Unable to read file.', 500);
        }

        return $data;
    }

    public function write(string $path, string $contents): void
    {
        $abs = $this->resolveConfined($path);
        $dir = dirname($abs);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new FileManagerException('Unable to create target directory.', 500);
        }
        if (file_put_contents($abs, $contents, LOCK_EX) === false) {
            throw new FileManagerException('Unable to write file.', 500);
        }
    }

    public function createDirectory(string $path): void
    {
        $abs = $this->resolveConfined($path);
        if (is_dir($abs)) {
            return;
        }
        if (!mkdir($abs, 0775, true) && !is_dir($abs)) {
            throw new FileManagerException('Unable to create folder.', 500);
        }
    }

    public function move(string $source, string $destination): void
    {
        $srcAbs = $this->resolveConfined($source);
        $dstAbs = $this->resolveConfined($destination);
        if (!file_exists($srcAbs)) {
            throw new FileManagerException('Source item not found.', 404);
        }
        $dstDir = dirname($dstAbs);
        if (!is_dir($dstDir)) {
            mkdir($dstDir, 0775, true);
        }
        if (!rename($srcAbs, $dstAbs)) {
            throw new FileManagerException('Unable to move or rename item.', 500);
        }
    }

    public function copy(string $source, string $destination): void
    {
        $srcAbs = $this->resolveConfined($source);
        $dstAbs = $this->resolveConfined($destination);
        if (!file_exists($srcAbs)) {
            throw new FileManagerException('Source item not found.', 404);
        }
        $this->copyRecursive($srcAbs, $dstAbs);
    }

    public function delete(string $path): void
    {
        $abs = $this->resolveConfined($path);
        if (!file_exists($abs)) {
            return;
        }
        $this->deleteRecursive($abs);
    }

    public function fileSize(string $path): int
    {
        $abs = $this->resolveConfined($path);
        if (!is_file($abs)) {
            return 0;
        }
        $size = filesize($abs);

        return is_int($size) ? $size : 0;
    }

    public function lastModified(string $path): int
    {
        $abs = $this->resolveConfined($path);
        $mtime = filemtime($abs);

        return is_int($mtime) ? $mtime : time();
    }

    public function computeStats(): array
    {
        $bytes = 0;
        $files = 0;
        $folders = 0;
        $this->accumulateStats($this->rootReal, $bytes, $files, $folders);

        return ['bytes' => $bytes, 'files' => $files, 'folders' => $folders];
    }

    /**
     * @param list<array{kind: 'file'|'folder', name: string, path: string, size: int, lastModified: int, createdAt: int, itemCount?: int}> $items
     */
    private function collectEntries(string $absDir, string $relDir, bool $recursive, int $depth, array &$items): void
    {
        $entries = scandir($absDir);
        if (!is_array($entries)) {
            return;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $full = $absDir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($full)) {
                continue;
            }
            $rel = $relDir === '' ? $entry : $relDir . '/' . $entry;
            $mtime = filemtime($full);
            $ctime = filectime($full);
            $tsMod = is_int($mtime) ? $mtime : time();
            $tsCreate = is_int($ctime) ? $ctime : $tsMod;

            if (is_dir($full)) {
                $items[] = [
                    'kind' => 'folder',
                    'name' => $entry,
                    'path' => $rel,
                    'size' => 0,
                    'lastModified' => $tsMod,
                    'createdAt' => $tsCreate,
                    'itemCount' => $this->countVisibleChildren($full),
                ];
                if ($recursive && $depth < 6) {
                    $this->collectEntries($full, $rel, true, $depth + 1, $items);
                }
            } elseif (is_file($full)) {
                $size = filesize($full);
                $items[] = [
                    'kind' => 'file',
                    'name' => $entry,
                    'path' => $rel,
                    'size' => is_int($size) ? $size : 0,
                    'lastModified' => $tsMod,
                    'createdAt' => $tsCreate,
                ];
            }
        }
    }

    private function countVisibleChildren(string $absDir): int
    {
        $entries = scandir($absDir);
        if (!is_array($entries)) {
            return 0;
        }
        $count = 0;
        foreach ($entries as $e) {
            if ($e !== '.' && $e !== '..' && !str_starts_with($e, '.')) {
                $count++;
            }
        }

        return $count;
    }

    private function accumulateStats(string $absDir, int &$bytes, int &$files, int &$folders): void
    {
        $entries = scandir($absDir);
        if (!is_array($entries)) {
            return;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $full = $absDir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($full)) {
                continue;
            }
            if (is_dir($full)) {
                $folders++;
                $this->accumulateStats($full, $bytes, $files, $folders);
            } elseif (is_file($full)) {
                $files++;
                $s = filesize($full);
                if (is_int($s)) {
                    $bytes += $s;
                }
            }
        }
    }

    private function isInsideRoot(string $realPath): bool
    {
        $normRoot = rtrim(str_replace('\\', '/', $this->rootReal), '/');
        $normTarget = rtrim(str_replace('\\', '/', $realPath), '/');
        if (DIRECTORY_SEPARATOR === '\\') {
            $normRoot = strtolower($normRoot);
            $normTarget = strtolower($normTarget);
        }

        return $normTarget === $normRoot || str_starts_with($normTarget, $normRoot . '/');
    }

    private function copyRecursive(string $src, string $dst): void
    {
        if (is_file($src)) {
            $dir = dirname($dst);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            copy($src, $dst);

            return;
        }
        if (!is_dir($dst)) {
            mkdir($dst, 0775, true);
        }
        $entries = scandir($src);
        if (!is_array($entries)) {
            return;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $this->copyRecursive($src . DIRECTORY_SEPARATOR . $entry, $dst . DIRECTORY_SEPARATOR . $entry);
        }
    }

    private function deleteRecursive(string $target): void
    {
        if (is_file($target) || is_link($target)) {
            unlink($target);

            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        /** @var SplFileInfo $file */
        foreach ($it as $file) {
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($target);
    }
}
