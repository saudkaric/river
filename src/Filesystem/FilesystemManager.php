<?php

declare(strict_types=1);

namespace River\Core\Filesystem;

use InvalidArgumentException;
use River\Core\Application;
use River\Core\Config\Config;

class FilesystemManager
{
    /** Koristi se kad aplikacija nema config/filesystems.php. */
    private const DEFAULT_DISKS = [
        'local'  => ['driver' => 'local', 'root' => 'storage/app'],
        'public' => ['driver' => 'local', 'root' => 'storage/app/public', 'url' => '/storage'],
    ];

    /** @var array<string, LocalDisk> */
    private array $disks = [];

    /** @var string[] privremeni folderi lažnih diskova */
    private array $fakeRoots = [];

    public function __construct(private Application $app, private Config $config) {}

    public function disk(?string $name = null): LocalDisk
    {
        $name ??= (string) $this->config->get('filesystems.default', 'local');

        return $this->disks[$name] ??= $this->resolve($name);
    }

    /** Zamjenjuje disk privremenim folderom, pa test ne dira prave fajlove. */
    public function fake(?string $name = null): LocalDisk
    {
        $name ??= (string) $this->config->get('filesystems.default', 'local');

        $root = sys_get_temp_dir() . '/river-fake-' . $name . '-' . bin2hex(random_bytes(6));
        mkdir($root, 0777, true);

        $this->fakeRoots[] = $root;

        return $this->disks[$name] = new LocalDisk($root, $this->diskConfig($name)['url'] ?? null);
    }

    public function cleanupFakes(): void
    {
        foreach ($this->fakeRoots as $root) {
            (new LocalDisk($root))->purge();
        }

        $this->fakeRoots = [];
    }

    private function diskConfig(string $name): ?array
    {
        $config = $this->config->get("filesystems.disks.$name") ?? self::DEFAULT_DISKS[$name] ?? null;

        return is_array($config) ? $config : null;
    }

    private function resolve(string $name): LocalDisk
    {
        $config = $this->diskConfig($name);

        if ($config === null) {
            throw new InvalidArgumentException("Filesystem disk [$name] is not defined.");
        }

        if (($config['driver'] ?? 'local') !== 'local') {
            throw new InvalidArgumentException("Unsupported filesystem driver [{$config['driver']}].");
        }

        $root = (string) ($config['root'] ?? '');

        if ($root === '') {
            throw new InvalidArgumentException("Disk [$name] has no root.");
        }

        return new LocalDisk(str_starts_with($root, '/') ? $root : $this->app->basePath($root), $config['url'] ?? null);
    }
}
