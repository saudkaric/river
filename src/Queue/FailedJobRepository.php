<?php

declare(strict_types=1);

namespace River\Core\Queue;

use River\Core\Database\Connection;
use Throwable;

class FailedJobRepository
{
    public function __construct(private Connection $db, private string $table = 'failed_jobs') {}

    public function store(string $connection, string $queue, string $payload, Throwable $e): int
    {
        return (int) $this->db->table($this->table)->insertGetId([
            'connection' => $connection,
            'queue'      => $queue,
            'payload'    => $payload,
            'exception'  => $e::class . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString(),
            'failed_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return array<int, array<string, mixed>> najnoviji prvi */
    public function all(): array
    {
        return $this->db->table($this->table)->orderBy('id', 'desc')->get();
    }

    public function find(int|string $id): ?array
    {
        return $this->db->table($this->table)->where('id', $id)->first();
    }

    public function forget(int|string $id): bool
    {
        return $this->db->table($this->table)->where('id', $id)->delete() > 0;
    }

    public function flush(): int
    {
        return $this->db->table($this->table)->delete();
    }

    public function count(): int
    {
        return $this->db->table($this->table)->count();
    }
}
