<?php

declare(strict_types=1);

namespace River\Core\Database;

use Closure;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

class Connection
{
    private ?PDO $pdo = null;

    public function __construct(private array $config) {}

    public function driver(): string
    {
        return $this->config['driver'] ?? 'mysql';
    }

    /** Zatvara vezu; sljedeći upit se ponovo spaja (worker nakon "server has gone away"). */
    public function disconnect(): void
    {
        $this->pdo = null;
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= $this->connect();
    }

    private function connect(): PDO
    {
        $c = $this->config;

        $dsn = match ($this->driver()) {
            'mysql'  => sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $c['host'], $c['port'], $c['database'], $c['charset'] ?? 'utf8mb4'),
            'pgsql'  => sprintf('pgsql:host=%s;port=%s;dbname=%s', $c['host'], $c['port'], $c['database']),
            'sqlite' => 'sqlite:' . $c['database'],
            default  => throw new RuntimeException("Unsupported database driver [{$this->driver()}]."),
        };

        return new PDO($dsn, $c['username'] ?? null, $c['password'] ?? null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }

    public function table(string $table): QueryBuilder
    {
        return new QueryBuilder($this, $table);
    }

    public function select(string $sql, array $bindings = []): array
    {
        return $this->run($sql, $bindings)->fetchAll();
    }

    public function selectOne(string $sql, array $bindings = []): ?array
    {
        return $this->select($sql, $bindings)[0] ?? null;
    }

    /** INSERT / UPDATE / DELETE / DDL. Vraća broj pogođenih redova. */
    public function statement(string $sql, array $bindings = []): int
    {
        return $this->run($sql, $bindings)->rowCount();
    }

    public function lastInsertId(): string
    {
        return $this->pdo()->lastInsertId();
    }

    public function transaction(Closure $callback): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();

        try {
            $result = $callback($this);
            $pdo->commit();

            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    private function run(string $sql, array $bindings): PDOStatement
    {
        $bindings = array_map(fn($v) => is_bool($v) ? (int) $v : $v, array_values($bindings));

        $stmt = $this->pdo()->prepare($sql);

        // int kao PARAM_INT: inače se sve šalje kao string, a `count(*) > '1'` na SQLite-u poredi tekst sa brojem
        foreach ($bindings as $i => $value) {
            $stmt->bindValue($i + 1, $value, match (true) {
                is_int($value)  => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default         => PDO::PARAM_STR,
            });
        }

        $stmt->execute();

        return $stmt;
    }
}
