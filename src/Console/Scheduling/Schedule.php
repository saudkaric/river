<?php

declare(strict_types=1);

namespace River\Core\Console\Scheduling;

use Closure;
use DateTimeInterface;
use InvalidArgumentException;
use River\Core\Queue\Job;

/**
 * Raspored zakazanih poslova. Definiše se u routes/console.php:
 *
 *     $schedule->command('tasks:remind')->dailyAt('08:00');
 *
 * Na serveru je dovoljan jedan cron red:  * * * * * php /putanja/craft schedule:run
 */
class Schedule
{
    /** @var Event[] */
    private array $events = [];

    private ?string $loadedFrom = null;

    public function __construct(private string $lockPath) {}

    /** @param string[] $args npr. ['--dry-run'] */
    public function command(string $name, array $args = []): Event
    {
        return $this->events[] = new Event($this->lockPath, $name, array_values($args));
    }

    public function call(Closure $callback, ?string $description = null): Event
    {
        $event = new Event($this->lockPath, null, [], $callback);

        if ($description !== null) {
            $event->name($description);
        }

        return $this->events[] = $event;
    }

    /** Stavlja job u red: $schedule->job(SendDigest::class)->daily(); */
    public function job(string $class, array $args = []): Event
    {
        if (!is_subclass_of($class, Job::class)) {
            throw new InvalidArgumentException("[$class] is not a Job.");
        }

        return $this->call(fn() => $class::dispatch(...$args), $class);
    }

    /** @return Event[] */
    public function events(): array
    {
        return $this->events;
    }

    /** @return Event[] */
    public function dueEvents(DateTimeInterface $now, ?string $environment = null): array
    {
        return array_values(array_filter($this->events, fn(Event $event) => $event->isDue($now, $environment)));
    }

    /** Učitava definicije (jednom po fajlu). U fajlu je dostupna varijabla $schedule. */
    public function loadFrom(string $path): static
    {
        if ($this->loadedFrom === $path) {
            return $this;
        }

        $this->loadedFrom = $path;

        if (is_file($path)) {
            (static function (self $schedule) use ($path) {
                require $path;
            })($this);
        }

        return $this;
    }
}
