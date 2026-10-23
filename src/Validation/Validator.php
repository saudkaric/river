<?php

declare(strict_types=1);

namespace River\Core\Validation;

use InvalidArgumentException;
use River\Core\Database\DB;

class Validator
{
    private array $errors = [];
    private bool $numeric = false;

    public function __construct(
        private array $data,
        private array $rules,
        private array $messages = [],
    ) {}

    public function fails(): bool
    {
        return $this->run() !== [];
    }

    public function errors(): array
    {
        return $this->run();
    }

    /** Vraća samo polja koja imaju pravila, ili baca ValidationException. */
    public function validate(): array
    {
        $errors = $this->run();

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $validated = [];

        foreach (array_keys($this->rules) as $field) {
            if (array_key_exists($field, $this->data)) {
                $validated[$field] = $this->data[$field];
            }
        }

        return $validated;
    }

    private function run(): array
    {
        $this->errors = [];

        foreach ($this->rules as $field => $ruleSet) {
            $rules = is_array($ruleSet) ? $ruleSet : explode('|', $ruleSet);
            $value = $this->data[$field] ?? null;

            $missing = $value === null || $value === [] || (is_string($value) && trim($value) === '');

            if ($missing) {
                if (in_array('required', $rules, true)) {
                    $this->fail($field, 'required', [], 'string');
                }

                continue; // prazno polje bez "required" preskače ostala pravila
            }

            $this->numeric = (bool) array_intersect(['integer', 'numeric'], $rules);

            foreach ($rules as $rule) {
                [$name, $params] = $this->parse($rule);

                if (in_array($name, ['required', 'nullable'], true)) {
                    continue;
                }

                $method = 'rule' . ucfirst($name);

                if (!method_exists($this, $method)) {
                    throw new InvalidArgumentException("Unknown validation rule [$name].");
                }

                if (!$this->$method($field, $value, $params)) {
                    $this->fail($field, $name, $params, $this->kind($value));
                }
            }
        }

        return $this->errors;
    }

    private function parse(string $rule): array
    {
        [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);

        $params = match (true) {
            $param === null   => [],
            $name === 'regex' => [$param],
            default           => explode(',', $param),
        };

        return [$name, $params];
    }

    private function kind(mixed $value): string
    {
        return match (true) {
            $this->numeric && is_numeric($value) => 'numeric',
            is_array($value)                     => 'array',
            default                              => 'string',
        };
    }

    private function size(mixed $value): int|float
    {
        return match ($this->kind($value)) {
            'numeric' => $value + 0,
            'array'   => count($value),
            default   => mb_strlen((string) $value),
        };
    }

    private function fail(string $field, string $rule, array $params, string $kind): void
    {
        $template = $this->messages["$field.$rule"] ?? $this->defaultMessage($rule, $kind);

        $this->errors[$field][] = strtr($template, [
            ':attribute' => str_replace('_', ' ', $field),
            ':min'       => $params[0] ?? '',
            ':max'       => $params[0] ?? '',
            ':other'     => $params[0] ?? '',
        ]);
    }

    private function defaultMessage(string $rule, string $kind): string
    {
        return match ($rule) {
            'required'  => 'The :attribute field is required.',
            'string'    => 'The :attribute must be text.',
            'integer'   => 'The :attribute must be an integer.',
            'numeric'   => 'The :attribute must be a number.',
            'boolean'   => 'The :attribute must be true or false.',
            'email'     => 'The :attribute must be a valid email address.',
            'url'       => 'The :attribute must be a valid URL.',
            'date'      => 'The :attribute is not a valid date.',
            'min'       => match ($kind) {
                'numeric' => 'The :attribute must be at least :min.',
                'array'   => 'The :attribute must have at least :min items.',
                default   => 'The :attribute must be at least :min characters.',
            },
            'max'       => match ($kind) {
                'numeric' => 'The :attribute must not be greater than :max.',
                'array'   => 'The :attribute must not have more than :max items.',
                default   => 'The :attribute must not be longer than :max characters.',
            },
            'in', 'exists' => 'The selected :attribute is invalid.',
            'confirmed' => 'The :attribute confirmation does not match.',
            'same'      => 'The :attribute must match :other.',
            'unique'    => 'The :attribute has already been taken.',
            'regex'     => 'The :attribute format is invalid.',
            default     => 'The :attribute is invalid.',
        };
    }

    // ---------- pravila ----------

    private function ruleString(string $field, mixed $value, array $p): bool  { return is_string($value); }
    private function ruleInteger(string $field, mixed $value, array $p): bool { return filter_var($value, FILTER_VALIDATE_INT) !== false; }
    private function ruleNumeric(string $field, mixed $value, array $p): bool { return is_numeric($value); }
    private function ruleBoolean(string $field, mixed $value, array $p): bool { return in_array($value, [true, false, 0, 1, '0', '1'], true); }
    private function ruleEmail(string $field, mixed $value, array $p): bool   { return is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false; }
    private function ruleUrl(string $field, mixed $value, array $p): bool     { return is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false; }
    private function ruleDate(string $field, mixed $value, array $p): bool    { return is_string($value) && strtotime($value) !== false; }

    private function ruleMin(string $field, mixed $value, array $p): bool { return $this->size($value) >= (float) ($p[0] ?? 0); }
    private function ruleMax(string $field, mixed $value, array $p): bool { return $this->size($value) <= (float) ($p[0] ?? 0); }

    private function ruleIn(string $field, mixed $value, array $p): bool
    {
        return is_scalar($value) && in_array((string) $value, $p, true);
    }

    private function ruleConfirmed(string $field, mixed $value, array $p): bool
    {
        return ($this->data[$field . '_confirmation'] ?? null) === $value;
    }

    private function ruleSame(string $field, mixed $value, array $p): bool
    {
        return ($this->data[$p[0] ?? ''] ?? null) === $value;
    }

    private function ruleRegex(string $field, mixed $value, array $p): bool
    {
        return is_scalar($value) && preg_match($p[0], (string) $value) === 1;
    }

    /** unique:tabela,kolona,ignoreId,idKolona */
    private function ruleUnique(string $field, mixed $value, array $p): bool
    {
        if (!is_scalar($value)) {
            return false;
        }

        [$table, $column, $ignore, $idColumn] = $p + [null, null, null, 'id'];

        $query = DB::table($table)->where($column ?: $field, $value);

        if ($ignore !== null && $ignore !== '') {
            $query->where($idColumn, '!=', $ignore);
        }

        return !$query->exists();
    }

    /** exists:tabela,kolona */
    private function ruleExists(string $field, mixed $value, array $p): bool
    {
        if (!is_scalar($value)) {
            return false;
        }

        return DB::table($p[0])->where($p[1] ?? $field, $value)->exists();
    }
}
