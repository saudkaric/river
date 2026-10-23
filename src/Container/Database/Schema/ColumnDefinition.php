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
}
