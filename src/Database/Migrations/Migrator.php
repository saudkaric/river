<?php

declare(strict_types=1);

namespace River\Core\Database\Migrations;

use Closure;
use River\Core\Application;
use River\Core\Database\Connection;
use River\Core\Database\Schema\Blueprint;
use River\Core\Database\Schema\Schema;
use RuntimeException;

class Migrator
{
    public function __construct(private Connection $connection, private Application $app) {}

    public function path(): string
    {
        return $this->app->basePath('database/migrations');
    }

    /** @return array<string, string> ime => putanja, sortirano po imenu (datumu) */
    public function files(): array
    {
        $files = glob($this->path() . '/*.php') ?: [];
        sort($files);

        $result = [];
        foreach ($files as $file) {
            $result[basename($file, '.php')] = $file;
        }

        return $result;
    }

    public function run(?Closure $onMigrated = null): array
    {
        $this->ensureRepository();

        $ran = array_flip($this->connection->table('migrations')->pluck('migration'));
        $pending = array_diff_key($this->files(), $ran);

        if ($pending === []) {
            return [];
        }

        $batch = (int) ($this->connection->table('migrations')->max('batch') ?? 0) + 1;
        $done = [];

        foreach ($pending as $name => $path) {
            $this->load($path)->up();
            $this->connection->table('migrations')->insert(['migration' => $name, 'batch' => $batch]);

            $done[] = $name;

            if ($onMigrated) {
                $onMigrated($name);
            }
        }

        return $done;
    }

    /** Vraća zadnji batch. */
    public function rollback(?Closure $onRolledBack = null): array
    {
        $this->ensureRepository();

        $batch = $this->connection->table('migrations')->max('batch');

        if ($batch === null) {
            return [];
        }

        $rows = $this->connection->table('migrations')
            ->where('batch', (int) $batch)
            ->orderBy('id', 'desc')
            ->get();

        $files = $this->files();
        $done = [];

        foreach ($rows as $row) {
            $name = $row['migration'];

            if (!isset($files[$name])) {
                throw new RuntimeException("Migration file for [$name] not found.");
            }

            $this->load($files[$name])->down();
            $this->connection->table('migrations')->where('id', $row['id'])->delete();

            $done[] = $name;

            if ($onRolledBack) {
                $onRolledBack($name);
            }
        }

        return $done;
    }

    /** @return array<int, array{0: string, 1: bool, 2: ?int}> */
    public function status(): array
    {
        $this->ensureRepository();

        $batches = [];
        foreach ($this->connection->table('migrations')->get() as $row) {
            $batches[$row['migration']] = (int) $row['batch'];
        }

        $result = [];
        foreach ($this->files() as $name => $path) {
            $result[] = [$name, isset($batches[$name]), $batches[$name] ?? null];
        }

        return $result;
    }

    private function load(string $path): Migration
    {
        $migration = require $path;

        if (!$migration instanceof Migration) {
            throw new RuntimeException("Migration file [$path] must return an instance of Migration.");
        }

        return $migration;
    }

    private function ensureRepository(): void
    {
        if (Schema::hasTable('migrations')) {
            return;
        }

        Schema::create('migrations', function (Blueprint $table) {
            $table->id();
            $table->string('migration');
            $table->integer('batch');
        });
    }
}
