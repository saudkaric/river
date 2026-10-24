<?php

declare(strict_types=1);

namespace River\Core\Cache;

use RuntimeException;

/** Čuva skalare i nizove (objekti se ne vraćaju kao objekti). */
class FileStore extends Store
{
    public function __construct(private string $directory) {}

    private function path(string $key): string
    {
        $hash = sha1($key);

        return $this->directory . '/' . substr($hash, 0, 2) . '/' . $hash;
    }

    private function ensureDirectory(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create cache directory [$dir].");
        }
    }

    private function encode(int $expires, mixed $value): string
    {
        return $expires . "\n" . serialize($value);
    }

    /** @return array{0: int, 1: mixed}|null [expires, value], null ako je prazno, neispravno ili isteklo */
    private function decode(string|false $raw): ?array
    {
        if ($raw === false || $raw === '') {
            return null;
        }

        $pos = strpos($raw, "\n");

        if ($pos === false) {
            return null;
        }

        $expires = (int) substr($raw, 0, $pos);

        if ($expires !== 0 && $expires < time()) {
            return null;
        }

        $payload = substr($raw, $pos + 1);
        $value = @unserialize($payload, ['allowed_classes' => false]);

        if ($value === false && $payload !== 'b:0;') {
            return null;
        }

        return [$expires, $value];
    }

    private function read(string $key): ?array
    {
        $fp = @fopen($this->path($key), 'r');

        if ($fp === false) {
            return null;
        }

        flock($fp, LOCK_SH);
        $raw = stream_get_contents($fp);
        flock($fp, LOCK_UN);
        fclose($fp);

        return $this->decode($raw);
    }

    public function put(string $key, mixed $value, int $ttl = 0): void
    {
        $path = $this->path($key);
        $this->ensureDirectory(dirname($path));

        $fp = fopen($path, 'c');

        if ($fp === false) {
            throw new RuntimeException("Cannot write cache file for key [$key].");
        }

        flock($fp, LOCK_EX);
        ftruncate($fp, 0);
        fwrite($fp, $this->encode($ttl > 0 ? time() + $ttl : 0, $value));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->read($key);

        return $entry === null ? $default : $entry[1];
    }

    public function forget(string $key): void
    {
        @unlink($this->path($key));
    }

    public function flush(): void
    {
        foreach (glob($this->directory . '/*', GLOB_ONLYDIR) ?: [] as $sub) {
            foreach (glob($sub . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($sub);
        }
    }

    public function increment(string $key, int $amount = 1, int $ttl = 0): int
    {
        $path = $this->path($key);
        $this->ensureDirectory(dirname($path));

        $fp = fopen($path, 'c+');

        if ($fp === false) {
            throw new RuntimeException("Cannot write cache file for key [$key].");
        }

        flock($fp, LOCK_EX);

        $entry = $this->decode(stream_get_contents($fp));

        if ($entry === null) {
            $expires = $ttl > 0 ? time() + $ttl : 0;
            $current = 0;
        } else {
            [$expires, $current] = $entry;
        }

        $value = (int) $current + $amount;

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, $this->encode($expires, $value));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);

        return $value;
    }

    public function ttl(string $key): ?int
    {
        $entry = $this->read($key);

        if ($entry === null || $entry[0] === 0) {
            return null;
        }

        return max(0, $entry[0] - time());
    }
}
