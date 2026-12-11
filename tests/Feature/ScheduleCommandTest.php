<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Config\Config;
use River\Core\Console\Commands\ScheduleListCommand;
use River\Core\Console\Commands\ScheduleRunCommand;
use River\Core\Console\Scheduling\Schedule;
use RuntimeException;
use Tests\Support\HelloCommand;
use Tests\TestCase;

class ScheduleCommandTest extends TestCase
{
    private function schedule(): Schedule
    {
        return $this->app->make(Schedule::class);
    }

    /** @return array{0: int, 1: string} */
    private function runSchedule(array $options = []): array
    {
        ob_start();
        $code = $this->app->make(ScheduleRunCommand::class)->handle([], $options);

        return [$code, (string) ob_get_clean()];
    }

    public function testScheduleIsASharedSingleton(): void
    {
        $this->assertSame($this->schedule(), $this->app->make(Schedule::class));
    }

    public function testNothingDueSaysSo(): void
    {
        $this->schedule()->command('app:hello')->dailyAt('08:00');

        [$code, $out] = $this->runSchedule(['at' => '2026-12-11 09:00']);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('No scheduled tasks are due.', $out);
        $this->assertStringNotContainsString('hello from app', $out);
    }

    public function testRunsDueCommandsThroughTheKernel(): void
    {
        $this->app->make(Config::class)->set('app.commands', [HelloCommand::class]);
        $this->schedule()->command('app:hello')->dailyAt('08:00');

        [$code, $out] = $this->runSchedule(['at' => '2026-12-11 08:00']);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Running: app:hello', $out);
        $this->assertStringContainsString('hello from app', $out);
        $this->assertStringContainsString('Done:    app:hello', $out);
    }

    public function testRunsDueClosuresOnly(): void
    {
        $ran = [];

        $this->schedule()->call(function () use (&$ran) { $ran[] = 'morning'; }, 'morning')->dailyAt('08:00');
        $this->schedule()->call(function () use (&$ran) { $ran[] = 'evening'; }, 'evening')->dailyAt('20:00');
        $this->schedule()->call(function () use (&$ran) { $ran[] = 'every'; }, 'every')->everyMinute();

        $this->runSchedule(['at' => '2026-12-11 08:00']);

        $this->assertSame(['morning', 'every'], $ran);
    }

    public function testAFailingTaskDoesNotStopTheOthersAndExitCodeIsOne(): void
    {
        $ran = [];

        $this->schedule()->call(function () { throw new RuntimeException('boom'); }, 'bad')->everyMinute();
        $this->schedule()->call(function () use (&$ran) { $ran[] = 'good'; }, 'good')->everyMinute();

        [$code, $out] = $this->runSchedule(['at' => '2026-12-11 08:00']);

        $this->assertSame(1, $code);
        $this->assertSame(['good'], $ran);
        $this->assertStringContainsString('Done:    good', $out);
    }

    public function testUnknownCommandCountsAsFailure(): void
    {
        $this->schedule()->command('no:such-command')->everyMinute();

        ob_start();
        $code = $this->app->make(ScheduleRunCommand::class)->handle([], ['at' => '2026-12-11 08:00']);
        ob_end_clean();

        $this->assertSame(1, $code);
    }

    public function testEnvironmentRestrictionUsesAppEnv(): void
    {
        $ran = 0;
        $this->schedule()->call(function () use (&$ran) { $ran++; }, 'prod')->everyMinute()->environments('production');

        $this->runSchedule(['at' => '2026-12-11 08:00']);

        $this->assertSame(0, $ran, 'testing okruženje nije production');

        $this->app->make(Config::class)->set('app.env', 'production');
        $this->runSchedule(['at' => '2026-12-11 08:00']);

        $this->assertSame(1, $ran);
    }

    public function testWithoutOverlappingSkipsAReentrantRun(): void
    {
        $runs = 0;

        $this->schedule()->call(function () use (&$runs) {
            $runs++;

            if ($runs === 1) {
                // dok se "prvo pokretanje" još izvršava, cron opet pokreće schedule:run
                ob_start();
                $this->app->make(ScheduleRunCommand::class)->handle([], ['at' => '2026-12-11 08:00']);
                $this->nested = (string) ob_get_clean();
            }
        }, 'slow')->everyMinute()->withoutOverlapping();

        $this->runSchedule(['at' => '2026-12-11 08:00']);

        $this->assertSame(1, $runs);
        $this->assertStringContainsString('Skipped: slow', $this->nested);
    }

    public function testLockIsReleasedAfterTheRun(): void
    {
        $runs = 0;
        $this->schedule()->call(function () use (&$runs) { $runs++; }, 'locked-then-free')->everyMinute()->withoutOverlapping();

        $this->runSchedule(['at' => '2026-12-11 08:00']);
        $this->runSchedule(['at' => '2026-12-11 08:01']);

        $this->assertSame(2, $runs);
    }

    public function testLockIsReleasedEvenWhenTheTaskThrows(): void
    {
        $runs = 0;
        $this->schedule()->call(function () use (&$runs) { $runs++; throw new RuntimeException('x'); }, 'throws')->everyMinute()->withoutOverlapping();

        $this->runSchedule(['at' => '2026-12-11 08:00']);
        $this->runSchedule(['at' => '2026-12-11 08:01']);

        $this->assertSame(2, $runs);
    }

    public function testInvalidAtOption(): void
    {
        [$code] = $this->runSchedule(['at' => 'not a date at all']);

        $this->assertSame(1, $code);
    }

    public function testListShowsEventsAndNextRun(): void
    {
        $this->schedule()->command('tasks:remind')->dailyAt('08:00');
        $this->schedule()->call(fn() => null, 'Cleanup')->hourly();

        ob_start();
        $code = $this->app->make(ScheduleListCommand::class)->handle([], []);
        $out = (string) ob_get_clean();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('0 8 * * *', $out);
        $this->assertStringContainsString('tasks:remind', $out);
        $this->assertStringContainsString('0 * * * *', $out);
        $this->assertStringContainsString('Cleanup', $out);
        $this->assertStringContainsString('next:', $out);
    }

    public function testListWithoutEvents(): void
    {
        ob_start();
        $this->app->make(ScheduleListCommand::class)->handle([], []);

        $this->assertStringContainsString('No scheduled tasks', (string) ob_get_clean());
    }

    public function testCommandsAreRegisteredInTheKernel(): void
    {
        ob_start();
        (new \River\Core\Console\Kernel($this->app))->run(['craft', 'list']);
        $out = (string) ob_get_clean();

        $this->assertStringContainsString('schedule:run', $out);
        $this->assertStringContainsString('schedule:list', $out);
    }

    private string $nested = '';
}
