<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use River\Core\Log\Logger;
use RuntimeException;

class LoggerTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir() . '/river-log-' . uniqid() . '.log';
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    public function testInterpolatesMessageAndAppendsContext(): void
    {
        (new Logger($this->path, 'debug', 'testing'))->info('User {id} logged in', ['id' => 5, 'ip' => '127.0.0.1']);

        $this->assertStringContainsString('testing.INFO: User 5 logged in {"id":5,"ip":"127.0.0.1"}', file_get_contents($this->path));
    }

    public function testMinimumLevelFiltersMessages(): void
    {
        $logger = new Logger($this->path, 'warning', 'testing');

        $logger->info('ignored');
        $this->assertFileDoesNotExist($this->path);

        $logger->warning('kept');
        $this->assertStringContainsString('testing.WARNING: kept', file_get_contents($this->path));
    }

    public function testNewlinesCannotForgeLogLines(): void
    {
        (new Logger($this->path, 'debug', 'testing'))->info("line1\nline2");

        $this->assertCount(1, file($this->path, FILE_IGNORE_NEW_LINES));
    }

    public function testExceptionIsLoggedInline(): void
    {
        (new Logger($this->path, 'debug', 'testing'))->error('Failed', ['exception' => new RuntimeException('boom')]);

        $this->assertStringContainsString('| RuntimeException: boom in', file_get_contents($this->path));
    }

    public function testInvalidLevelThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Logger($this->path, 'nonsense');
    }
}
