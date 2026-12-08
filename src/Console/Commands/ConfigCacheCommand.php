<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Config\Config;
use River\Core\Console\Command;

class ConfigCacheCommand extends Command
{
    protected string $name = 'config:cache';
    protected string $description = 'Cache all config files (and the env() values in them) into a single file';

    public function handle(array $args, array $options): int
    {
        // uvijek iz config/ foldera, nikad iz postojećeg keša
        $items = Config::fromDirectory($this->app->basePath('config'))->all();

        if (($path = $this->findUncacheable($items)) !== null) {
            $this->error("Config value [$path] is a closure or object and cannot be cached.");

            return 1;
        }

        $file = $this->app->configCachePath();

        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }

        $tmp = $file . '.' . getmypid() . '.tmp';

        file_put_contents($tmp, "<?php\n\n// generisano komandom: php craft config:cache\nreturn " . var_export($items, true) . ";\n");
        rename($tmp, $file);

        $this->info('Configuration cached.');
        $this->comment('Promjene u .env ili config/ ne važe dok ne pokreneš config:cache ponovo (ili config:clear).');

        return 0;
    }

    private function findUncacheable(array $items, string $prefix = ''): ?string
    {
        foreach ($items as $key => $value) {
            $path = $prefix . $key;

            if (is_array($value)) {
                if (($found = $this->findUncacheable($value, $path . '.')) !== null) {
                    return $found;
                }
            } elseif (is_object($value) || is_resource($value)) {
                return $path;
            }
        }

        return null;
    }
}
