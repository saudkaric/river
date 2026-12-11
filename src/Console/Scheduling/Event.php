<?php

declare(strict_types=1);

namespace River\Core\Console\Scheduling;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use River\Core\Console\Kernel;
use RuntimeException;

/** Jedan zakazani posao: craft komanda ili closure, plus kad se pokreće. */
class Event
{
    public const SKIPPED = -1;

    private string $expression = '* * * * *';
    private ?DateTimeZone $timezone = null;
    private ?string $name = null;
    private bool $withoutOverlapping = false;

    /** @var Closure[] */
    private array $filters = [];

    /** @var Closure[] */
    private array $rejects = [];

    /** @var string[] */
    private array $environments = [];

    /** @param string[] $args */
    public function __construct(
        private string $lockPath,
        private ?string $command = null,
        private array $args = [],
        private ?Closure $callback = null,
    ) {}

    // ---------- kada ----------

    public function cron(string $expression): static
    {
        new CronExpression($expression);   // odmah odbij pogrešan izraz

        $this->expression = $expression;

        return $this;
    }

    public function everyMinute(): static          { return $this->minutes('*'); }
    public function everyTwoMinutes(): static      { return $this->minutes('*/2'); }
    public function everyFiveMinutes(): static     { return $this->minutes('*/5'); }
    public function everyTenMinutes(): static      { return $this->minutes('*/10'); }
    public function everyFifteenMinutes(): static  { return $this->minutes('*/15'); }
    public function everyThirtyMinutes(): static   { return $this->minutes('*/30'); }

    public function hourly(): static { return $this->hourlyAt(0); }

    public function hourlyAt(int $minute): static
    {
        return $this->splice(0, (string) $this->within($minute, 0, 59))->splice(1, '*');
    }

    public function daily(): static { return $this->dailyAt('0:00'); }

    /** dailyAt('08:30') */
    public function dailyAt(string $time): static
    {
        return $this->at($time);
    }

    /** Postavlja samo sat i minutu (ostala polja ostaju): ->weekdays()->at('07:15') */
    public function at(string $time): static
    {
        if (!preg_match('/^(\d{1,2})(?::(\d{2}))?$/', trim($time), $m)) {
            throw new InvalidArgumentException("Invalid time [$time]; use HH:MM.");
        }

        return $this
            ->splice(0, (string) $this->within((int) ($m[2] ?? 0), 0, 59))
            ->splice(1, (string) $this->within((int) $m[1], 0, 23));
    }

    public function twiceDaily(int $first = 1, int $second = 13): static
    {
        return $this->splice(0, '0')->splice(1, $this->within($first, 0, 23) . ',' . $this->within($second, 0, 23));
    }

    /** Nedjelja u ponoć. */
    public function weekly(): static { return $this->weeklyOn(0, '0:00'); }

    /** weeklyOn(1, '08:00') = ponedjeljkom u 8 (0 = nedjelja). */
    public function weeklyOn(int $day, string $time = '0:00'): static
    {
        return $this->at($time)->days($day);
    }

    public function monthly(): static { return $this->monthlyOn(1, '0:00'); }

    public function monthlyOn(int $day = 1, string $time = '0:00'): static
    {
        return $this->at($time)->splice(2, (string) $this->within($day, 1, 31));
    }

    // ---------- koji dani ----------

    public function weekdays(): static { return $this->splice(4, '1-5'); }
    public function weekends(): static { return $this->splice(4, '0,6'); }
    public function sundays(): static    { return $this->days(0); }
    public function mondays(): static    { return $this->days(1); }
    public function tuesdays(): static   { return $this->days(2); }
    public function wednesdays(): static { return $this->days(3); }
    public function thursdays(): static  { return $this->days(4); }
    public function fridays(): static    { return $this->days(5); }
    public function saturdays(): static  { return $this->days(6); }

    /** days(1, 3, 5) ili days([1, 3, 5]); 0 = nedjelja */
    public function days(int|array ...$days): static
    {
        $flat = array_map(fn($d) => $this->within((int) $d, 0, 6), array_merge(...array_map(fn($d) => (array) $d, $days)));

        return $this->splice(4, implode(',', array_unique($flat)));
    }

    public function timezone(string $timezone): static
    {
        $this->timezone = new DateTimeZone($timezone);

        return $this;
    }

    // ---------- uslovi ----------

    /** Pokreće se samo ako closure vrati true. */
    public function when(Closure $condition): static
    {
        $this->filters[] = $condition;

        return $this;
    }

    /** Preskače se ako closure vrati true. */
    public function skip(Closure $condition): static
    {
        $this->rejects[] = $condition;

        return $this;
    }

    /** environments('production') ili environments(['production', 'staging']) */
    public function environments(string|array ...$environments): static
    {
        $this->environments = array_merge($this->environments, ...array_map(fn($e) => (array) $e, $environments));

        return $this;
    }

    /** Ako se prethodno pokretanje još izvršava, ovo se preskače (flock, pa se oslobađa i pri padu procesa). */
    public function withoutOverlapping(): static
    {
        $this->withoutOverlapping = true;

        return $this;
    }

    public function name(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    // ---------- čitanje ----------

    public function expression(): string
    {
        return $this->expression;
    }

    public function description(): string
    {
        return $this->name ?? ($this->command !== null ? trim($this->command . ' ' . implode(' ', $this->args)) : 'Closure');
    }

    public function isDue(DateTimeInterface $now, ?string $environment = null): bool
    {
        if ($this->environments !== [] && !in_array($environment, $this->environments, true)) {
            return false;
        }

        if (!(new CronExpression($this->expression))->isDue($this->inTimezone($now))) {
            return false;
        }

        foreach ($this->filters as $filter) {
            if (!$filter()) {
                return false;
            }
        }

        foreach ($this->rejects as $reject) {
            if ($reject()) {
                return false;
            }
        }

        return true;
    }

    public function nextRun(DateTimeInterface $from): ?DateTimeImmutable
    {
        return (new CronExpression($this->expression))->nextRun($this->inTimezone($from));
    }

    // ---------- izvršavanje ----------

    /** @return int 0 = uspjeh, SKIPPED = prethodno pokretanje još traje, ostalo = greška */
    public function run(Kernel $kernel): int
    {
        $lock = null;

        if ($this->withoutOverlapping) {
            $lock = $this->acquireLock();

            if ($lock === null) {
                return self::SKIPPED;
            }
        }

        try {
            if ($this->callback !== null) {
                ($this->callback)();

                return 0;
            }

            return $kernel->run(['craft', (string) $this->command, ...$this->args]);
        } finally {
            if ($lock !== null) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    // ---------- interno ----------

    private function minutes(string $minuteField): static
    {
        return $this->splice(0, $minuteField)->splice(1, '*');
    }

    private function inTimezone(DateTimeInterface $at): DateTimeImmutable
    {
        $at = DateTimeImmutable::createFromInterface($at);

        return $this->timezone ? $at->setTimezone($this->timezone) : $at;
    }

    private function splice(int $position, string $value): static
    {
        $fields = explode(' ', $this->expression);
        $fields[$position] = $value;
        $expression = implode(' ', $fields);

        new CronExpression($expression);

        $this->expression = $expression;

        return $this;
    }

    private function within(int $value, int $min, int $max): int
    {
        if ($value < $min || $value > $max) {
            throw new InvalidArgumentException("Value [$value] must be between $min and $max.");
        }

        return $value;
    }

    /** @return resource|null */
    private function acquireLock()
    {
        if (!is_dir($this->lockPath) && !mkdir($this->lockPath, 0777, true) && !is_dir($this->lockPath)) {
            throw new RuntimeException("Cannot create lock directory [{$this->lockPath}].");
        }

        $handle = fopen($this->lockPath . '/schedule-' . md5($this->description()) . '.lock', 'c');

        if ($handle === false) {
            throw new RuntimeException('Cannot open the schedule lock file.');
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return $handle;
    }
}
