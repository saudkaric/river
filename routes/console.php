<?php

/** @var River\Core\Console\Scheduling\Schedule $schedule */

// Zakazani poslovi. Na serveru treba samo jedan cron red:
//   * * * * * php /putanja/do/craft schedule:run
//
// $schedule->command('queue:restart')->daily();
// $schedule->command('some:command', ['--option'])->weekdays()->at('08:30')->withoutOverlapping();
// $schedule->call(fn() => cache_cleanup())->hourly();
// $schedule->job(App\Jobs\SendDigest::class)->mondays()->at('07:00');
