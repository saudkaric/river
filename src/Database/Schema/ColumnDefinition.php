<?php

declare(strict_types=1);

namespace River\Core\Database\Schema;

class ColumnDefinition
{
    public bool $isNullable = false;
    public bool $hasDefault = false;
    public mixed $defaultValue = null;
    public bool $usesCurrent = false;
    public bool $isUnique = false;
    public bool $isIndex = false;
    public ?array $references = null;
    public ?string $onDelete = null;

    /** Samo za Schema::table(): iza koje kolone se dodaje (MySQL). */
    public ?string $after = null;

    /** Samo za Schema::table(): mijenja postojeću kolonu umjesto dodavanja (MySQL). */
    public bool $isChange = false;

    public function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly array $params = [],
    ) {}

    public function nullable(bool $value = true): static
    {
        $this->isNullable = $value;

        return $this;
    }

    public function default(mixed $value): static
    {
        $this->hasDefault = true;
        $this->defaultValue = $value;

        return $this;
    }

    public function useCurrent(): static
    {
        $this->usesCurrent = true;

        return $this;
    }

    public function unique(): static
    {
        $this->isUnique = true;

        return $this;
    }

    public function index(): static
    {
        $this->isIndex = true;

        return $this;
    }

    /** foreignId('user_id')->constrained() => users(id) */
    public function constrained(?string $table = null, string $column = 'id'): static
    {
        $table ??= preg_replace('/_id$/', '', $this->name) . 's';
        $this->references = [$table, $column];

        return $this;
    }

    public function cascadeOnDelete(): static
    {
        $this->onDelete = 'cascade';

        return $this;
    }

    /** Schema::table(): nova kolona ide iza zadate (samo MySQL, SQLite ignoriše). */
    public function after(string $column): static
    {
        $this->after = $column;

        return $this;
    }

    /**
     * Schema::table(): mijenja kolonu. Definicija se ZAMJENJUJE u cijelosti,
     * pa navedi sve što kolona treba imati (nullable, default...). Samo MySQL.
     */
    public function change(): static
    {
        $this->isChange = true;

        return $this;
    }
}
