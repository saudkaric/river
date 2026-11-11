<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Cache\FileStore;
use River\Core\Cache\RateLimiter;

class CacheTest extends TestCase
{
    private string $dir;
    private FileStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/river-cache-' . uniqid();
        $this->store = new FileStore($this->dir);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->dir);

        parent::tearDown();
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            is_dir("$dir/$item") ? $this->removeDirectory("$dir/$item") : unlink("$dir/$item");
        }

        rmdir($dir);
    }

    public function testPutGetAndDefault(): void
    {
        $this->store->put('a', 'value');

        $this->assertSame('value', $this->store->get('a'));
        $this->assertNull($this->store->get('missing'));
        $this->assertSame('fallback', $this->store->get('missing', 'fallback'));
    }

    public function testStoresFalseNullAndArrays(): void
    {
        $this->store->put('f', false);
        $this->store->put('n', null);
        $this->store->put('arr', ['x' => [1, 2]]);

        $this->assertFalse($this->store->get('f', 'default'));
        $this->assertTrue($this->store->has('f'));
        $this->assertTrue($this->store->has('n'));
        $this->assertSame(['x' => [1, 2]], $this->store->get('arr'));
    }

    public function testForgetAndPull(): void
    {
        $this->store->put('a', 1);
        $this->store->put('b', 2);

        $this->store->forget('a');

        $this->assertFalse($this->store->has('a'));
        $this->assertSame(2, $this->store->pull('b'));
        $this->assertFalse($this->store->has('b'));
    }

    public function testRememberRunsCallbackOnlyOnce(): void
    {
        $calls = 0;
        $callback = function () use (&$calls) {
            $calls++;

            return 'computed';
        };

        $this->assertSame('computed', $this->store->remember('k', 60, $callback));
        $this->assertSame('computed', $this->store->remember('k', 60, $callback));
        $this->assertSame(1, $calls);
    }

    public function testIncrement(): void
    {
        $this->assertSame(1, $this->store->increment('hits', 1, 60));
        $this->assertSame(2, $this->store->increment('hits', 1, 60));
        $this->assertSame(7, $this->store->increment('hits', 5, 60));
        $this->assertSame(7, $this->store->get('hits'));
    }

    public function testTtl(): void
    {
        $this->store->put('with', 'v', 60);
        $this->store->put('without', 'v');

        $this->assertGreaterThanOrEqual(59, $this->store->ttl('with'));
        $this->assertLessThanOrEqual(60, $this->store->ttl('with'));
        $this->assertNull($this->store->ttl('without'));
        $this->assertNull($this->store->ttl('missing'));
    }

    public function testExpiredEntriesDisappear(): void
    {
        $this->store->put('short', 'v', 1);
        sleep(2);

        $this->assertNull($this->store->get('short'));
        $this->assertFalse($this->store->has('short'));
    }

    public function testFlush(): void
    {
        $this->store->put('a', 1);
        $this->store->put('b', 2);

        $this->store->flush();

        $this->assertFalse($this->store->has('a'));
        $this->assertFalse($this->store->has('b'));
    }

    public function testRateLimiter(): void
    {
        $limiter = new RateLimiter($this->store);

        $this->assertFalse($limiter->tooManyAttempts('k', 3));

        $limiter->hit('k', 60);
        $limiter->hit('k', 60);
        $this->assertFalse($limiter->tooManyAttempts('k', 3));
        $this->assertSame(1, $limiter->remaining('k', 3));

        $limiter->hit('k', 60);
        $this->assertTrue($limiter->tooManyAttempts('k', 3));
        $this->assertSame(0, $limiter->remaining('k', 3));
        $this->assertGreaterThan(0, $limiter->availableIn('k'));
        $this->assertLessThanOrEqual(60, $limiter->availableIn('k'));

        $limiter->clear('k');
        $this->assertFalse($limiter->tooManyAttempts('k', 3));
    }
}
