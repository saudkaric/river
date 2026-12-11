<?php

declare(strict_types=1);

namespace River\Core\Console\Scheduling;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Standardni 5-poljni cron izraz: minuta sat dan-u-mjesecu mjesec dan-u-sedmici.
 * Podržano: *, brojevi, liste (1,15), rasponi (1-5), koraci (npr. 0-30/5 ili korak 10 nad zvjezdicom). Dani u sedmici 0-7 (0 i 7 = nedjelja).
 * Kao i u klasičnom cronu: ako su i dan-u-mjesecu i dan-u-sedmici zadati, dovoljan je da važi jedan od njih.
 */
final class CronExpression
{
    /** @var array<int, array<int, true>> minute, sati, dani u mjesecu, mjeseci, dani u sedmici */
    private array $fields;

    private bool $domRestricted;
    private bool $dowRestricted;

    public function __construct(private string $expression)
    {
        $parts = preg_split('/\s+/', trim($expression)) ?: [];

        if (count($parts) !== 5) {
            throw new InvalidArgumentException("Invalid cron expression [$expression]: expected 5 fields.");
        }

        $this->fields = [
            $this->parseField($parts[0], 0, 59),
            $this->parseField($parts[1], 0, 23),
            $this->parseField($parts[2], 1, 31),
            $this->parseField($parts[3], 1, 12),
            $this->parseDayOfWeek($parts[4]),
        ];

        $this->domRestricted = !str_starts_with($parts[2], '*');
        $this->dowRestricted = !str_starts_with($parts[4], '*');
    }

    public function expression(): string
    {
        return $this->expression;
    }

    public function isDue(DateTimeInterface $at): bool
    {
        return isset($this->fields[0][(int) $at->format('i')], $this->fields[1][(int) $at->format('G')], $this->fields[3][(int) $at->format('n')])
            && $this->dayMatches((int) $at->format('j'), (int) $at->format('w'));
    }

    /** Prvi trenutak (na minutu) strogo poslije $after, ili null ako ga nema u sljedećih ~5 godina (npr. 31. februar). */
    public function nextRun(DateTimeInterface $after): ?DateTimeImmutable
    {
        $time = DateTimeImmutable::createFromInterface($after)->setTime((int) $after->format('G'), (int) $after->format('i'))->modify('+1 minute');
        $lastYear = (int) $time->format('Y') + 5;

        while ((int) $time->format('Y') <= $lastYear) {
            if (!isset($this->fields[3][(int) $time->format('n')])) {
                $time = $time->modify('first day of next month')->setTime(0, 0);
            } elseif (!$this->dayMatches((int) $time->format('j'), (int) $time->format('w'))) {
                $time = $time->modify('+1 day')->setTime(0, 0);
            } elseif (!isset($this->fields[1][(int) $time->format('G')])) {
                $time = $time->setTime((int) $time->format('G'), 0)->modify('+1 hour');
            } elseif (!isset($this->fields[0][(int) $time->format('i')])) {
                $time = $time->modify('+1 minute');
            } else {
                return $time;
            }
        }

        return null;
    }

    private function dayMatches(int $dayOfMonth, int $dayOfWeek): bool
    {
        $dom = isset($this->fields[2][$dayOfMonth]);
        $dow = isset($this->fields[4][$dayOfWeek]);

        return $this->domRestricted && $this->dowRestricted ? ($dom || $dow) : ($dom && $dow);
    }

    private function parseDayOfWeek(string $field): array
    {
        $values = $this->parseField($field, 0, 7);

        if (isset($values[7])) {
            unset($values[7]);
            $values[0] = true;
        }

        return $values;
    }

    /** @return array<int, true> */
    private function parseField(string $field, int $min, int $max): array
    {
        $values = [];

        foreach (explode(',', $field) as $part) {
            if (!preg_match('/^(?:(\*)|(\d+)(?:-(\d+))?)(?:\/(\d+))?$/', $part, $m)) {
                throw $this->invalid($field);
            }

            $step = isset($m[4]) && $m[4] !== '' ? (int) $m[4] : 1;

            if ($step < 1) {
                throw $this->invalid($field);
            }

            if ($m[1] === '*') {
                [$from, $to] = [$min, $max];
            } else {
                $from = (int) $m[2];
                $to = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : (isset($m[4]) && $m[4] !== '' ? $max : $from);
            }

            if ($from < $min || $to > $max || $from > $to) {
                throw $this->invalid($field);
            }

            for ($v = $from; $v <= $to; $v += $step) {
                $values[$v] = true;
            }
        }

        return $values;
    }

    private function invalid(string $field): InvalidArgumentException
    {
        return new InvalidArgumentException("Invalid cron expression [{$this->expression}]: bad field [$field].");
    }
}
