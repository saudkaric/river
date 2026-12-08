<?php

declare(strict_types=1);

namespace River\Core\Queue;

use River\Core\Database\Connection;
use River\Core\Database\QueryBuilder;

class DatabaseQueue implements QueueDriver
{
    public function __construct(
        private Connection $db,
        private string $table = 'jobs',
        /** Rezervacija starija od ovoga (worker je pao usred joba) smatra se istekla. */
        private int $retryAfter = 90,
    ) {}

    public function push(Job $job, string $queue, int $delay = 0): string|int
    {
        return $this->pushRaw(JobPayload::make($job), $queue, $delay);
    }

    public function pushRaw(string $payload, string $queue, int $delay = 0): string|int
    {
        $now = time();

        return $this->db->table($this->table)->insertGetId([
            'queue'        => $queue,
            'payload'      => $payload,
            'attempts'     => 0,
            'reserved_at'  => null,
            'available_at' => $now + max(0, $delay),
            'created_at'   => $now,
        ]);
    }

    public function pop(string $queue): ?ReservedJob
    {
        // Rezervacija je "optimistična": UPDATE uspije samo za jednog workera jer uslov uključuje attempts.
        for ($try = 0; $try < 5; $try++) {
            $now = time();

            $row = $this->available($queue, $now)->orderBy('id')->first();

            if ($row === null) {
                return null;
            }

            $claimed = $this->db->table($this->table)
                ->where('id', $row['id'])
                ->where('attempts', $row['attempts'])
                ->update(['reserved_at' => $now, 'attempts' => (int) $row['attempts'] + 1]);

            if ($claimed === 1) {
                return new ReservedJob($this, (int) $row['id'], $queue, (string) $row['payload'], (int) $row['attempts'] + 1);
            }
        }

        return null;
    }

    public function size(string $queue): int
    {
        return $this->db->table($this->table)->where('queue', $queue)->count();
    }

    public function clear(string $queue): int
    {
        return $this->db->table($this->table)->where('queue', $queue)->delete();
    }

    public function delete(string|int $id): void
    {
        $this->db->table($this->table)->where('id', $id)->delete();
    }

    public function release(string|int $id, int $delay): void
    {
        $this->db->table($this->table)->where('id', $id)->update([
            'reserved_at'  => null,
            'available_at' => time() + max(0, $delay),
        ]);
    }

    private function available(string $queue, int $now): QueryBuilder
    {
        $expired = $now - $this->retryAfter;

        return $this->db->table($this->table)
            ->where('queue', $queue)
            ->where(function ($q) use ($now, $expired) {
                $q->where(function ($q) use ($now) {
                    $q->whereNull('reserved_at')->where('available_at', '<=', $now);
                })->orWhere(function ($q) use ($expired) {
                    $q->where('reserved_at', '<=', $expired);
                });
            });
    }
}
