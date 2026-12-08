<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Application;
use River\Core\Cache\Store;
use River\Core\Config\Config;
use River\Core\Console\Commands\ConfigCacheCommand;
use River\Core\Console\Commands\ConfigClearCommand;
use River\Core\Console\Commands\OptimizeClearCommand;
use River\Core\Console\Commands\OptimizeCommand;
use River\Core\Console\Commands\QueueRestartCommand;
use River\Core\Queue\Worker;
use Tests\TestCase;

class ConfigCacheTest extends TestCase
{
    protected function tearDown(): void
    {
        if (isset($this->app) && is_file($this->app->configCachePath())) {
            unlink($this->app->configCachePath());
        }

        parent::tearDown();
    }

    /** @return array{0: int, 1: string} */
    private function command(string $class): array
    {
        ob_start();
        $code = $this->app->make($class)->handle([], []);

        return [$code, (string) ob_get_clean()];
    }

    public function testCachePathComesFromEnvAndNeverPointsAtTheRealOne(): void
    {
        $this->assertStringContainsString('storage/testing/', $this->app->configCachePath());
    }

    public function testConfigCacheWritesAllConfigAsPhpArray(): void
    {
        [$code, $out] = $this->command(ConfigCacheCommand::class);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Configuration cached', $out);
        $this->assertFileExists($this->app->configCachePath());

        $cached = require $this->app->configCachePath();

        $this->assertSame(Config::fromDirectory($this->app->basePath('config'))->all(), $cached);
        $this->assertSame('River', $cached['app']['name'] ?? 'River');
        $this->assertArrayHasKey('queue', $cached);
        $this->assertArrayHasKey('database', $cached);
    }

    public function testNewApplicationReadsTheCachedConfig(): void
    {
        file_put_contents($this->app->configCachePath(), "<?php return ['app' => ['name' => 'Cached!', 'providers' => []]];");

        $second = new Application(dirname(__DIR__, 2));
        restore_error_handler();   // drugi Application je registrovao još jedan error handler

        $this->assertSame('Cached!', $second->make(Config::class)->get('app.name'));
    }

    public function testConfigClearRemovesTheCache(): void
    {
        $this->command(ConfigCacheCommand::class);

        $this->command(ConfigClearCommand::class);

        $this->assertFileDoesNotExist($this->app->configCachePath());

        $second = new Application(dirname(__DIR__, 2));
        restore_error_handler();

        $this->assertNotNull($second->make(Config::class)->get('database'));
    }

    public function testConfigClearWithoutCacheIsHarmless(): void
    {
        $this->assertSame(0, $this->command(ConfigClearCommand::class)[0]);
    }

    public function testOptimizeCachesAndOptimizeClearRemoves(): void
    {
        $this->assertSame(0, $this->command(OptimizeCommand::class)[0]);
        $this->assertFileExists($this->app->configCachePath());

        $this->app->make(Store::class)->put('some-key', 'value');

        $this->assertSame(0, $this->command(OptimizeClearCommand::class)[0]);
        $this->assertFileDoesNotExist($this->app->configCachePath());
        $this->assertNull($this->app->make(Store::class)->get('some-key'));
    }

    public function testQueueRestartSetsTheSignalWorkersWatch(): void
    {
        $store = $this->app->make(Store::class);
        $this->assertNull($store->get(Worker::RESTART_KEY));

        $this->assertSame(0, $this->command(QueueRestartCommand::class)[0]);

        $this->assertNotNull($store->get(Worker::RESTART_KEY));
    }
}
