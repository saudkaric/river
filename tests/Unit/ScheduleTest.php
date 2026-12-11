<?php

declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use River\Core\Console\Scheduling\Schedule;

class ScheduleTest extends TestCase
{
    private Schedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schedule = new Schedule(sys_get_temp_dir() . '/river-schedule-' . uniqid());
    }

    private function expression(callable $configure): string
    {
        $event = $this->schedule->command('x');
        $configure($event);

        return $event->expression();
    }

    public function testFrequencyHelpersBuildCronExpressions(): void
    {
        $cases = [
            '* * * * *'      => fn($e) => $e->everyMinute(),
            '*/2 * * * *'    => fn($e) => $e->everyTwoMinutes(),
            '*/5 * * * *'    => fn($e) => $e->everyFiveMinutes(),
            '*/10 * * * *'   => fn($e) => $e->everyTenMinutes(),
            '*/15 * * * *'   => fn($e) => $e->everyFifteenMinutes(),
            '*/30 * * * *'   => fn($e) => $e->everyThirtyMinutes(),
            '0 * * * *'      => fn($e) => $e->hourly(),
            '17 * * * *'     => fn($e) => $e->hourlyAt(17),
            '0 0 * * *'      => fn($e) => $e->daily(),
            '30 8 * * *'     => fn($e) => $e->dailyAt('08:30'),
            '0 8 * * *'      => fn($e) => $e->dailyAt('8'),
            '0 1,13 * * *'   => fn($e) => $e->twiceDaily(),
            '0 6,18 * * *'   => fn($e) => $e->twiceDaily(6, 18),
            '0 0 * * 0'      => fn($e) => $e->weekly(),
            '0 9 * * 1'      => fn($e) => $e->weeklyOn(1, '9:00'),
            '0 0 1 * *'      => fn($e) => $e->monthly(),
            '45 7 15 * *'    => fn($e) => $e->monthlyOn(15, '07:45'),
        ];

        foreach ($cases as $expected => $configure) {
            $this->assertSame($expected, $this->expression($configure), $expected);
        }
    }

    public function testDayConstraintsCombineWithTimeInAnyOrder(): void
    {
        $this->assertSame('15 7 * * 1-5', $this->expression(fn($e) => $e->weekdays()->at('07:15')));
        $this->assertSame('15 7 * * 1-5', $this->expression(fn($e) => $e->at('07:15')->weekdays()));
        $this->assertSame('0 0 * * 0,6', $this->expression(fn($e) => $e->daily()->weekends()));
        $this->assertSame('0 8 * * 1', $this->expression(fn($e) => $e->dailyAt('8:00')->mondays()));
        $this->assertSame('0 8 * * 1,3,5', $this->expression(fn($e) => $e->dailyAt('8:00')->days(1, 3, 5)));
        $this->assertSame('0 8 * * 2,4', $this->expression(fn($e) => $e->dailyAt('8:00')->days([2, 4])));
    }

    public function testCustomCronAndValidation(): void
    {
        $this->assertSame('5 4 * * *', $this->expression(fn($e) => $e->cron('5 4 * * *')));

        foreach ([fn($e) => $e->cron('nope'), fn($e) => $e->dailyAt('25:00'), fn($e) => $e->dailyAt('8:61'), fn($e) => $e->hourlyAt(60), fn($e) => $e->days(7), fn($e) => $e->monthlyOn(32)] as $bad) {
            try {
                $bad($this->schedule->command('y'));
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDueEventsAtAGivenTime(): void
    {
        $morning = $this->schedule->command('a')->dailyAt('08:00');
        $every5 = $this->schedule->command('b')->everyFiveMinutes();
        $monday = $this->schedule->command('c')->mondays()->at('08:00');

        $friday = new DateTimeImmutable('2026-12-11 08:00');   // petak
        $this->assertSame([$morning, $every5], $this->schedule->dueEvents($friday));

        $monday8 = new DateTimeImmutable('2026-12-14 08:00');
        $this->assertSame([$morning, $every5, $monday], $this->schedule->dueEvents($monday8));

        $this->assertSame([], $this->schedule->dueEvents(new DateTimeImmutable('2026-12-11 08:03')));
    }

    public function testWhenAndSkipFilters(): void
    {
        $this->schedule->command('always')->everyMinute();
        $this->schedule->command('when-true')->everyMinute()->when(fn() => true);
        $this->schedule->command('when-false')->everyMinute()->when(fn() => false);
        $this->schedule->command('skipped')->everyMinute()->skip(fn() => true);
        $this->schedule->command('not-skipped')->everyMinute()->skip(fn() => false);

        $names = array_map(fn($e) => $e->description(), $this->schedule->dueEvents(new DateTimeImmutable('2026-12-11 08:00')));

        $this->assertSame(['always', 'when-true', 'not-skipped'], $names);
    }

    public function testEnvironments(): void
    {
        $this->schedule->command('prod-only')->everyMinute()->environments('production');
        $this->schedule->command('multi')->everyMinute()->environments(['staging', 'production']);
        $this->schedule->command('anywhere')->everyMinute();

        $now = new DateTimeImmutable('2026-12-11 08:00');
        $names = fn(?string $env) => array_map(fn($e) => $e->description(), $this->schedule->dueEvents($now, $env));

        $this->assertSame(['prod-only', 'multi', 'anywhere'], $names('production'));
        $this->assertSame(['multi', 'anywhere'], $names('staging'));
        $this->assertSame(['anywhere'], $names('local'));
        $this->assertSame(['anywhere'], $names(null));
    }

    public function testTimezoneShiftsTheClock(): void
    {
        $event = $this->schedule->command('sarajevo')->dailyAt('08:00')->timezone('Europe/Sarajevo');

        // decembar: Sarajevo = UTC+1
        $this->assertTrue($event->isDue(new DateTimeImmutable('2026-12-11 07:00', new \DateTimeZone('UTC'))));
        $this->assertFalse($event->isDue(new DateTimeImmutable('2026-12-11 08:00', new \DateTimeZone('UTC'))));
    }

    public function testNextRun(): void
    {
        $event = $this->schedule->command('a')->dailyAt('08:00');

        $this->assertSame('2026-12-12 08:00', $event->nextRun(new DateTimeImmutable('2026-12-11 08:00'))->format('Y-m-d H:i'));
    }

    public function testDescriptions(): void
    {
        $this->assertSame('tasks:remind', $this->schedule->command('tasks:remind')->description());
        $this->assertSame('tasks:remind --dry-run', $this->schedule->command('tasks:remind', ['--dry-run'])->description());
        $this->assertSame('Closure', $this->schedule->call(fn() => null)->description());
        $this->assertSame('Cleanup', $this->schedule->call(fn() => null, 'Cleanup')->description());
        $this->assertSame('Renamed', $this->schedule->command('x')->name('Renamed')->description());
    }

    public function testJobMustBeAJobClass(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->schedule->job(\stdClass::class);
    }

    public function testLoadFromRunsTheFileOnceWithScheduleInScope(): void
    {
        $file = sys_get_temp_dir() . '/river-console-' . uniqid() . '.php';
        file_put_contents($file, "<?php\n\$schedule->command('from:file')->hourly();\n");

        $this->schedule->loadFrom($file)->loadFrom($file);

        $this->assertCount(1, $this->schedule->events());
        $this->assertSame('from:file', $this->schedule->events()[0]->description());

        unlink($file);
    }

    public function testLoadFromMissingFileIsFine(): void
    {
        $this->schedule->loadFrom('/definitely/not/here.php');

        $this->assertSame([], $this->schedule->events());
    }
}
