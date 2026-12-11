<?php

declare(strict_types=1);

namespace River\Core\Validation;

use InvalidArgumentException;
use River\Core\Database\DB;
use River\Core\Filesystem\MimeTypes;
use River\Core\Http\UploadedFile;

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

    /** "docs.*" => "docs.0", "docs.1", ... prema podacima (jedan nivo, dovoljno za nizove fajlova i tagova) */
    private function expandedRules(): array
    {
        $expanded = [];

        foreach ($this->rules as $field => $ruleSet) {
            if (!str_ends_with((string) $field, '.*')) {
                $expanded[$field] = $ruleSet;

                continue;
            }

            $prefix = substr((string) $field, 0, -2);
            $items = $this->lookup($prefix);

            foreach (is_array($items) ? array_keys($items) : [] as $key) {
                $expanded["$prefix.$key"] = $ruleSet;
            }
        }

        return $expanded;
    }

    /** Vrijednost polja; "a.b" ulazi u ugniježđene nizove, a ključ sa tačkom u ravnim podacima ima prednost. */
    private function lookup(string $field): mixed
    {
        if (array_key_exists($field, $this->data)) {
            return $this->data[$field];
        }

        $value = $this->data;

        foreach (explode('.', $field) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    private function run(): array
    {
        $this->errors = [];

        foreach ($this->expandedRules() as $field => $ruleSet) {
            $rules = is_array($ruleSet) ? $ruleSet : explode('|', $ruleSet);
            $value = $this->lookup($field);

            $missing = $value === null || $value === [] || (is_string($value) && trim($value) === '');

            if ($missing) {
                if (in_array('required', $rules, true)) {
                    $this->fail($field, 'required', [], 'string');
                } elseif (in_array('accepted', $rules, true)) {
                    $this->fail($field, 'accepted', [], 'string');   // nečekirana kućica = polje nije poslano
                }

                continue; // prazno polje bez "required" preskače ostala pravila
            }

            $this->numeric = (bool) array_intersect(['integer', 'numeric'], $rules);

            foreach ($rules as $rule) {
                [$name, $params] = $this->parse($rule);

                if (in_array($name, ['required', 'nullable'], true)) {
                    continue;
                }

                $method = 'rule' . str_replace('_', '', ucwords($name, '_'));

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
            in_array($name, ['regex', 'date_format'], true) => [$param],
            default           => explode(',', $param),
        };

        return [$name, $params];
    }

    private function kind(mixed $value): string
    {
        return match (true) {
            $value instanceof UploadedFile       => 'file',
            $this->numeric && is_numeric($value) => 'numeric',
            is_array($value)                     => 'array',
            default                              => 'string',
        };
    }

    private function size(mixed $value): int|float
    {
        return match ($this->kind($value)) {
            'numeric' => $value + 0,
            'file'    => $value->size() / 1024,   // kilobajti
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
            ':max'       => $rule === 'between' ? ($params[1] ?? '') : ($params[0] ?? ''),
            ':other'     => $params[0] ?? '',
            ':size'      => $params[0] ?? '',
            ':digits'    => $params[0] ?? '',
            ':date'      => $params[0] ?? '',
            ':format'    => $params[0] ?? '',
            ':values'    => implode(', ', $params),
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
            'file'      => 'The :attribute must be a file that uploaded successfully.',
            'image'     => 'The :attribute must be an image (jpg, png, gif or webp).',
            'mimes', 'mimetypes' => 'The :attribute must be a file of type: :values.',
            'min'       => match ($kind) {
                'file'    => 'The :attribute must be at least :min kilobytes.',
                'numeric' => 'The :attribute must be at least :min.',
                'array'   => 'The :attribute must have at least :min items.',
                default   => 'The :attribute must be at least :min characters.',
            },
            'max'       => match ($kind) {
                'file'    => 'The :attribute must not be greater than :max kilobytes.',
                'numeric' => 'The :attribute must not be greater than :max.',
                'array'   => 'The :attribute must not have more than :max items.',
                default   => 'The :attribute must not be longer than :max characters.',
            },
            'between'   => match ($kind) {
                'file'    => 'The :attribute must be between :min and :max kilobytes.',
                'numeric' => 'The :attribute must be between :min and :max.',
                'array'   => 'The :attribute must have between :min and :max items.',
                default   => 'The :attribute must be between :min and :max characters.',
            },
            'size'      => match ($kind) {
                'file'    => 'The :attribute must be :size kilobytes.',
                'numeric' => 'The :attribute must be :size.',
                'array'   => 'The :attribute must contain :size items.',
                default   => 'The :attribute must be :size characters.',
            },
            'array'     => 'The :attribute must be a list.',
            'digits'    => 'The :attribute must be :digits digits.',
            'alpha'     => 'The :attribute may only contain letters.',
            'alpha_num' => 'The :attribute may only contain letters and numbers.',
            'alpha_dash' => 'The :attribute may only contain letters, numbers, dashes and underscores.',
            'date_format' => 'The :attribute does not match the format :format.',
            'after'     => 'The :attribute must be a date after :date.',
            'after_or_equal' => 'The :attribute must be a date after or equal to :date.',
            'before'    => 'The :attribute must be a date before :date.',
            'before_or_equal' => 'The :attribute must be a date before or equal to :date.',
            'different' => 'The :attribute and :other must be different.',
            'accepted'  => 'The :attribute must be accepted.',
            'starts_with' => 'The :attribute must start with one of: :values.',
            'ends_with' => 'The :attribute must end with one of: :values.',
            'ip'        => 'The :attribute must be a valid IP address.',
            'in', 'not_in', 'exists' => 'The selected :attribute is invalid.',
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

    private function ruleFile(string $field, mixed $value, array $p): bool  { return $value instanceof UploadedFile && $value->isValid(); }
    private function ruleImage(string $field, mixed $value, array $p): bool { return $value instanceof UploadedFile && $value->isValid() && $value->isImage(); }

    /** mimes:jpg,png,pdf: tip se određuje iz sadržaja fajla, a ne iz njegovog imena */
    private function ruleMimes(string $field, mixed $value, array $p): bool
    {
        if (!$value instanceof UploadedFile || !$value->isValid()) {
            return false;
        }

        $allowed = array_merge(...array_map(fn($ext) => MimeTypes::forExtension($ext), $p ?: ['']));

        return in_array($value->mimeType(), $allowed, true);
    }

    /** mimetypes:image/png,application/pdf */
    private function ruleMimetypes(string $field, mixed $value, array $p): bool
    {
        return $value instanceof UploadedFile && $value->isValid() && in_array($value->mimeType(), $p, true);
    }

    private function ruleArray(string $field, mixed $value, array $p): bool   { return is_array($value); }
    private function ruleAlpha(string $field, mixed $value, array $p): bool  { return is_string($value) && preg_match('/^\p{L}+$/u', $value) === 1; }
    private function ruleAlphaNum(string $field, mixed $value, array $p): bool  { return is_string($value) && preg_match('/^[\p{L}\p{N}]+$/u', $value) === 1; }
    private function ruleAlphaDash(string $field, mixed $value, array $p): bool { return is_string($value) && preg_match('/^[\p{L}\p{N}_-]+$/u', $value) === 1; }
    private function ruleIp(string $field, mixed $value, array $p): bool     { return is_string($value) && filter_var($value, FILTER_VALIDATE_IP) !== false; }

    private function ruleDigits(string $field, mixed $value, array $p): bool
    {
        return is_scalar($value) && preg_match('/^\d{' . (int) ($p[0] ?? 0) . '}$/', (string) $value) === 1;
    }

    private function ruleBetween(string $field, mixed $value, array $p): bool
    {
        $size = $this->size($value);

        return $size >= (float) ($p[0] ?? 0) && $size <= (float) ($p[1] ?? 0);
    }

    private function ruleSize(string $field, mixed $value, array $p): bool { return $this->size($value) == (float) ($p[0] ?? 0); }

    private function ruleAccepted(string $field, mixed $value, array $p): bool
    {
        return in_array($value, [true, 1, '1', 'on', 'yes', 'true'], true);
    }

    private function ruleDifferent(string $field, mixed $value, array $p): bool
    {
        return ($this->data[$p[0] ?? ''] ?? null) !== $value;
    }

    private function ruleNotIn(string $field, mixed $value, array $p): bool
    {
        return is_scalar($value) && !in_array((string) $value, $p, true);
    }

    private function ruleStartsWith(string $field, mixed $value, array $p): bool
    {
        return is_string($value) && array_filter($p, fn($x) => $x !== '' && str_starts_with($value, $x)) !== [];
    }

    private function ruleEndsWith(string $field, mixed $value, array $p): bool
    {
        return is_string($value) && array_filter($p, fn($x) => $x !== '' && str_ends_with($value, $x)) !== [];
    }

    /** date_format:Y-m-d  (strogo: 2026-02-31 ne prolazi) */
    private function ruleDateFormat(string $field, mixed $value, array $p): bool
    {
        $format = $p[0] ?? '';

        if (!is_string($value) || $format === '') {
            return false;
        }

        $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);

        return $date !== false && $date->format($format) === $value;
    }

    private function ruleAfter(string $field, mixed $value, array $p): bool          { return $this->compareDates($value, $p, fn($a, $b) => $a > $b); }
    private function ruleAfterOrEqual(string $field, mixed $value, array $p): bool   { return $this->compareDates($value, $p, fn($a, $b) => $a >= $b); }
    private function ruleBefore(string $field, mixed $value, array $p): bool         { return $this->compareDates($value, $p, fn($a, $b) => $a < $b); }
    private function ruleBeforeOrEqual(string $field, mixed $value, array $p): bool  { return $this->compareDates($value, $p, fn($a, $b) => $a <= $b); }

    /** Parametar je datum ("2026-01-01", "today") ili ime drugog polja iz istih podataka. */
    private function compareDates(mixed $value, array $p, callable $compare): bool
    {
        $other = $p[0] ?? '';
        $other = array_key_exists($other, $this->data) ? $this->data[$other] : $other;

        if (!is_string($value) || !is_string($other)) {
            return false;
        }

        $a = strtotime($value);
        $b = strtotime($other);

        return $a !== false && $b !== false && $compare($a, $b);
    }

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
