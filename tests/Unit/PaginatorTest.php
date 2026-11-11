<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Pagination\Paginator;

class PaginatorTest extends TestCase
{
    private function paginator(): Paginator
    {
        return new Paginator(['a', 'b'], 25, 10, 3, '/users', ['q' => 'x', 'page' => 9]);
    }

    public function testCalculatesPages(): void
    {
        $p = $this->paginator();

        $this->assertSame(3, $p->lastPage());
        $this->assertSame(21, $p->from());
        $this->assertSame(22, $p->to());
        $this->assertFalse($p->hasMorePages());
        $this->assertTrue($p->hasPages());
    }

    public function testUrlKeepsQueryAndReplacesPage(): void
    {
        $this->assertSame('/users?q=x&page=1', $this->paginator()->url(1));
    }

    public function testLinks(): void
    {
        $html = $this->paginator()->links();

        $this->assertStringContainsString('<strong>3</strong>', $html);
        $this->assertStringContainsString('href="/users?q=x&amp;page=2"', $html);
    }

    public function testJsonShape(): void
    {
        $this->assertSame([
            'data'         => ['a', 'b'],
            'current_page' => 3,
            'per_page'     => 10,
            'total'        => 25,
            'last_page'    => 3,
            'from'         => 21,
            'to'           => 22,
        ], $this->paginator()->jsonSerialize());
    }

    public function testCountAndIteration(): void
    {
        $this->assertCount(2, $this->paginator());
        $this->assertSame(['a', 'b'], iterator_to_array($this->paginator()));
    }

    public function testEmptyPaginator(): void
    {
        $p = new Paginator([], 0, 10, 1);

        $this->assertSame(1, $p->lastPage());
        $this->assertSame(0, $p->from());
        $this->assertSame(0, $p->to());
        $this->assertFalse($p->hasPages());
        $this->assertSame('', $p->links());
    }
}
