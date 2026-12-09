<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Config\Config;
use River\Core\Console\Kernel;
use Tests\Support\HelloCommand;
use Tests\TestCase;

class AppCommandsTest extends TestCase
{
    private function craft(array $argv): string
    {
        ob_start();
        (new Kernel($this->app))->run($argv);

        return (string) ob_get_clean();
    }

    public function testCommandsFromConfigAreRegistered(): void
    {
        $this->app->make(Config::class)->set('app.commands', [HelloCommand::class]);

        $this->assertStringContainsString('app:hello', $this->craft(['craft', 'list']));
        $this->assertStringContainsString('hello from app', $this->craft(['craft', 'app:hello']));
    }

    public function testWithoutConfigOnlyCoreCommandsExist(): void
    {
        $this->assertStringNotContainsString('app:hello', $this->craft(['craft', 'list']));
    }
}
