<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Config\Config;
use River\Core\Support\Env;

class ConfigAndEnvTest extends TestCase
{
    private const KEYS = ['RIVER_TEST_PLAIN', 'RIVER_TEST_QUOTED', 'RIVER_TEST_COMMENT', 'RIVER_TEST_IGNORED', 'RIVER_TEST_BOOL', 'RIVER_TEST_EMPTY'];

    protected function tearDown(): void
    {
        foreach (self::KEYS as $key) {
            unset($_ENV[$key]);
            putenv($key);
        }

        parent::tearDown();
    }

    public function testConfigDotNotation(): void
    {
        $config = new Config(['app' => ['name' => 'River', 'debug' => false]]);

        $this->assertSame('River', $config->get('app.name'));
        $this->assertFalse($config->get('app.debug'));
        $this->assertSame('x', $config->get('app.missing', 'x'));
        $this->assertNull($config->get('nothing.here'));
    }

    public function testConfigSetCreatesNestedKeys(): void
    {
        $config = new Config();
        $config->set('mail.from.address', 'a@b.c');

        $this->assertSame('a@b.c', $config->get('mail.from.address'));
        $this->assertSame(['from' => ['address' => 'a@b.c']], $config->get('mail'));
    }

    public function testConfigFromDirectory(): void
    {
        $dir = sys_get_temp_dir() . '/river-config-' . uniqid();
        mkdir($dir);
        file_put_contents("$dir/app.php", "<?php return ['name' => 'FromFile'];");

        try {
            $this->assertSame('FromFile', Config::fromDirectory($dir)->get('app.name'));
        } finally {
            unlink("$dir/app.php");
            rmdir($dir);
        }
    }

    public function testEnvParsing(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, implode("\n", [
            'RIVER_TEST_PLAIN=hello',
            'RIVER_TEST_QUOTED="hello world"',
            'RIVER_TEST_COMMENT=value # a comment',
            '# RIVER_TEST_IGNORED=x',
            'RIVER_TEST_BOOL=true',
            'RIVER_TEST_EMPTY=empty',
        ]));

        try {
            Env::load($file);
        } finally {
            unlink($file);
        }

        $this->assertSame('hello', Env::get('RIVER_TEST_PLAIN'));
        $this->assertSame('hello world', Env::get('RIVER_TEST_QUOTED'));
        $this->assertSame('value', Env::get('RIVER_TEST_COMMENT'));
        $this->assertNull(Env::get('RIVER_TEST_IGNORED'));
        $this->assertTrue(Env::get('RIVER_TEST_BOOL'));
        $this->assertSame('', Env::get('RIVER_TEST_EMPTY'));
        $this->assertSame('fallback', Env::get('RIVER_TEST_MISSING', 'fallback'));
    }
}
