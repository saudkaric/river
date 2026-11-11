<?php

declare(strict_types=1);

namespace River\Core\Pagination;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use River\Core\Http\Request;
use Traversable;

class Paginator implements Countable, IteratorAggregate, JsonSerializable
{
    public function __construct(
        private array $items,
        private int $total,
        private int $perPage,
        private int $currentPage,
        private string $path = '/',
        private array $query = [],
    ) {
        unset($this->query['page']);
    }

    /** Čita stranicu i URL iz trenutnog requesta (?page=2), ako request postoji. */
    public static function make(array $items, int $total, int $perPage, int $page): static
    {
        $path = '/';
        $query = [];

        if (app()->has(Request::class)) {
            $request = app(Request::class);
            $path = $request->uri();
            $query = $request->query();
        }

        return new static($items, $total, $perPage, $page, $path, $query);
    }

    public static function currentPageFromRequest(): int
    {
        if (!app()->has(Request::class)) {
            return 1;
        }

        return max(1, (int) app(Request::class)->query('page', 1));
    }

    public function withItems(array $items): static
    {
        $clone = clone $this;
        $clone->items = $items;

        return $clone;
    }

    public function items(): array      { return $this->items; }
    public function total(): int        { return $this->total; }
    public function perPage(): int      { return $this->perPage; }
    public function currentPage(): int  { return $this->currentPage; }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function hasPages(): bool
    {
        return $this->lastPage() > 1;
    }

    public function hasMorePages(): bool
    {
        return $this->currentPage < $this->lastPage();
    }

    public function from(): int
    {
        return $this->total === 0 ? 0 : ($this->currentPage - 1) * $this->perPage + 1;
    }

    public function to(): int
    {
        return $this->total === 0 ? 0 : $this->from() + count($this->items) - 1;
    }

    public function url(int $page): string
    {
        return $this->path . '?' . http_build_query([...$this->query, 'page' => $page]);
    }

    /** HTML linkovi: {!! $users->links() !!} */
    public function links(): string
    {
        $last = $this->lastPage();

        if ($last <= 1) {
            return '';
        }

        $html = '<nav style="display:flex;gap:.5rem;align-items:center;margin:1rem 0">';

        $html .= $this->currentPage > 1
            ? $this->anchor('&laquo; Prev', $this->currentPage - 1)
            : '<span style="opacity:.5">&laquo; Prev</span>';

        $previous = 0;

        for ($page = 1; $page <= $last; $page++) {
            if ($page !== 1 && $page !== $last && abs($page - $this->currentPage) > 2) {
                continue;
            }

            if ($page - $previous > 1) {
                $html .= '<span>&hellip;</span>';
            }

            $html .= $page === $this->currentPage
                ? '<strong>' . $page . '</strong>'
                : $this->anchor((string) $page, $page);

            $previous = $page;
        }

        $html .= $this->currentPage < $last
            ? $this->anchor('Next &raquo;', $this->currentPage + 1)
            : '<span style="opacity:.5">Next &raquo;</span>';

        return $html . '</nav>';
    }

    private function anchor(string $label, int $page): string
    {
        return '<a href="' . e($this->url($page)) . '">' . $label . '</a>';
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function jsonSerialize(): array
    {
        return [
            'data'         => $this->items,
            'current_page' => $this->currentPage,
            'per_page'     => $this->perPage,
            'total'        => $this->total,
            'last_page'    => $this->lastPage(),
            'from'         => $this->from(),
            'to'           => $this->to(),
        ];
    }
}
