<?php

declare(strict_types=1);

namespace River\Core\Filesystem;

use InvalidArgumentException;
use LogicException;
use River\Core\Http\UploadedFile;
use RuntimeException;

/** Disk na lokalnom fajl sistemu. Sve putanje su relativne u odnosu na $root i ne mogu izaći iz njega. */
class LocalDisk
{
    public function __construct(private string $root, private ?string $urlBase = null)
    {
        $this->root = rtrim($root, '/');
    }

    public function root(): string
    {
        return $this->root;
    }

    /** Apsolutna putanja fajla (nakon provjere da ostaje unutar korijena diska). */
    public function path(string $path = ''): string
    {
        $segments = [];

        if (str_contains($path, "\0")) {
            throw new InvalidArgumentException('Invalid path.');
        }

        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                throw new InvalidArgumentException("Path [$path] must not contain '..'.");
            }

            $segments[] = $segment;
        }

        return $segments === [] ? $this->root : $this->root . '/' . implode('/', $segments);
    }

    public function exists(string $path): bool
    {
        return is_file($this->path($path));
    }

    public function get(string $path): string
    {
        $contents = $this->exists($path) ? file_get_contents($this->path($path)) : false;

        if ($contents === false) {
            throw new RuntimeException("File [$path] not found.");
        }

        return $contents;
    }

    public function put(string $path, string $contents): bool
    {
        $target = $this->path($path);

        $this->ensureDirectory(dirname($target));

        return file_put_contents($target, $contents, LOCK_EX) !== false;
    }

    /**
     * Čuva upload. Vraća relativnu putanju ("notes/ab12.png") ili false ako upload nije ispravan.
     * Bez $name se koristi slučajno ime (hashName), nikad klijentovo.
     */
    public function putFile(string $directory, UploadedFile $file, ?string $name = null): string|false
    {
        if (!$file->isValid()) {
            return false;
        }

        $name ??= $file->hashName();

        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\')) {
            throw new InvalidArgumentException("Invalid file name [$name].");
        }

        $relative = trim($directory, '/') === '' ? $name : trim($directory, '/') . '/' . $name;
        $target = $this->path($relative);

        $this->ensureDirectory(dirname($target));

        return copy($file->path(), $target) ? $relative : false;
    }

    public function delete(string|array $paths): bool
    {
        $ok = true;

        foreach ((array) $paths as $path) {
            $file = $this->path($path);

            if (is_file($file) && !unlink($file)) {
                $ok = false;
            }
        }

        return $ok;
    }

    public function size(string $path): int
    {
        return $this->exists($path) ? (int) filesize($this->path($path)) : throw new RuntimeException("File [$path] not found.");
    }

    public function mimeType(string $path): string
    {
        $mime = $this->exists($path) ? (new \finfo(FILEINFO_MIME_TYPE))->file($this->path($path)) : false;

        return is_string($mime) ? $mime : 'application/octet-stream';
    }

    public function copy(string $from, string $to): bool
    {
        $target = $this->path($to);
        $this->ensureDirectory(dirname($target));

        return $this->exists($from) && copy($this->path($from), $target);
    }

    public function move(string $from, string $to): bool
    {
        $target = $this->path($to);
        $this->ensureDirectory(dirname($target));

        return $this->exists($from) && rename($this->path($from), $target);
    }

    public function makeDirectory(string $path): bool
    {
        $this->ensureDirectory($this->path($path));

        return true;
    }

    public function deleteDirectory(string $path): bool
    {
        $dir = $this->path($path);

        if ($dir === $this->root) {
            throw new LogicException('Refusing to delete the disk root.');
        }

        return $this->removeTree($dir);
    }

    /** Briše sve, uključujući sam folder diska. Za privremene (fake) diskove u testovima. */
    public function purge(): bool
    {
        return $this->removeTree($this->root);
    }

    private function removeTree(string $dir): bool
    {
        if (!is_dir($dir)) {
            return true;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        return rmdir($dir);
    }

    /** @return string[] relativne putanje fajlova u folderu (bez podfoldera), sortirano */
    public function files(string $directory = ''): array
    {
        $dir = $this->path($directory);
        $found = [];

        foreach (is_dir($dir) ? scandir($dir) : [] as $entry) {
            if (is_file($dir . '/' . $entry)) {
                $found[] = trim(trim($directory, '/') . '/' . $entry, '/');
            }
        }

        sort($found);

        return $found;
    }

    /** Javni URL (samo za diskove sa "url", npr. public => /storage/notes/a.png). */
    public function url(string $path): string
    {
        if ($this->urlBase === null) {
            throw new LogicException('This disk has no public URL.');
        }

        $this->path($path);   // isto pravilo o ".." kao i svugdje

        return rtrim($this->urlBase, '/') . '/' . ltrim(str_replace('\\', '/', $path), '/');
    }

    private function ensureDirectory(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create directory [$dir].");
        }
    }
}
