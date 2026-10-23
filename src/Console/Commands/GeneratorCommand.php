<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Console\Command;

abstract class GeneratorCommand extends Command
{
    abstract protected function directory(): string;

    abstract protected function rootNamespace(): string;

    abstract protected function stub(string $namespace, string $class): string;

    public function handle(array $args, array $options): int
    {
        $name = $args[0] ?? null;

        if ($name === null) {
            $this->error('Not enough arguments (missing: name).');

            return 1;
        }

        $name = trim(str_replace('\\', '/', $name), '/');

        if (!preg_match('#^[A-Za-z_][A-Za-z0-9_]*(/[A-Za-z_][A-Za-z0-9_]*)*$#', $name)) {
            $this->error("Invalid name [$name].");

            return 1;
        }

        $parts = explode('/', $name);
        $class = array_pop($parts);
        $namespace = implode('\\', [$this->rootNamespace(), ...$parts]);

        $relative = $this->directory() . ($parts ? '/' . implode('/', $parts) : '') . "/$class.php";
        $path = $this->app->basePath($relative);

        if (is_file($path) && !isset($options['force'])) {
            $this->error("$relative already exists. Use --force to overwrite.");

            return 1;
        }

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $this->stub($namespace, $class));
        $this->info("Created: $relative");

        return 0;
    }
}
