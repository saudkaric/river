<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\UserRegistered;
use App\Listeners\SendWelcomeEmail;
use App\Mail\WelcomeMail;
use RuntimeException;
use River\Core\Config\Config;
use River\Core\Console\Commands\QueueClearCommand;
use River\Core\Console\Commands\QueueFailedCommand;
use River\Core\Console\Commands\QueueFlushCommand;
use River\Core\Console\Commands\QueueForgetCommand;
use River\Core\Console\Commands\QueueRetryCommand;
use River\Core\Console\Commands\QueueWorkCommand;
use River\Core\Database\DB;
use River\Core\Events\Dispatcher;
use River\Core\Queue\CallQueuedListener;
use River\Core\Queue\Job;
use River\Core\Queue\Queue;
use River\Core\Queue\QueueManager;
use River\Core\Queue\ShouldQueue;
use River\Core\Queue\Worker;
use App\Models\User;
use Tests\TestCase;
use Throwable;

class QueueTestRecorder
{
    public static array $log = [];
}

class QueueTestJob extends Job
{
    public function __construct(public string $value = 'x') {}

    public function handle(): void
    {
        QueueTestRecorder::$log[] = 'ran:' . $this->value;
    }
}

class QueueFailingJob extends Job
{
    public int $tries = 3;
    public int|array $backoff = [10, 60];

    public function handle(): void
    {
        throw new RuntimeException('boom');
    }

    public function failed(Throwable $e): void
    {
        QueueTestRecorder::$log[] = 'failed:' . $e->getMessage();
    }
}

class QueueOnceJob extends Job
{
    public int $tries = 1;

    public function handle(): void
    {
        throw new RuntimeException('once');
    }
}

class QueueUnlimitedJob extends Job
{
    public int $tries = 0;

    public function handle(): void
    {
        throw new RuntimeException('again');
    }
}

class QueueAttemptsJob extends Job
{
    public int $tries = 3;

    public function handle(): void
    {
        QueueTestRecorder::$log[] = 'attempt:' . $this->attempts();

        if ($this->attempts() < 2) {
            throw new RuntimeException('first');
        }
    }
}

class QueueModelJob extends Job
{
    public function __construct(private User $user, private array $others = []) {}

    public function handle(): void
    {
        QueueTestRecorder::$log[] = 'user:' . $this->user->name;
        QueueTestRecorder::$log[] = 'others:' . implode(',', array_map(fn(User $u) => $u->name, $this->others));
    }
}

class QueueDependencyJob extends Job
{
    public function handle(Dispatcher $events): void
    {
        QueueTestRecorder::$log[] = 'di:' . $events::class;
    }
}

class QueueRestartingJob extends Job
{
    public function handle(): void
    {
        app(\River\Core\Cache\Store::class)->put(Worker::RESTART_KEY, 'deploy');
    }
}

class QueueClosureJob extends Job
{
    public $callback;

    public function handle(): void {}
}

class QueueTestListener implements ShouldQueue
{
    public int $tries = 2;
    public ?string $queue = 'listeners';

    public function handle(UserRegistered $event): void
    {
        QueueTestRecorder::$log[] = 'listener:' . $event->user->email;
    }

    public function failed(UserRegistered $event, Throwable $e): void
    {
        QueueTestRecorder::$log[] = 'listener-failed:' . $e->getMessage();
    }
}

class QueueTest extends TestCase
{
    protected bool $useDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();

        QueueTestRecorder::$log = [];
        $this->app->make(Config::class)->set('queue.default', 'database');
    }

    // ---------- pomoćne ----------

    private function worker(): Worker
    {
        return $this->app->make(Worker::class);
    }

    /** Obradi jedan job; false ako nema ničeg raspoloživog. */
    private function work(array $queues = ['default']): bool
    {
        return $this->worker()->runNextJob('database', $queues);
    }

    private function makeAvailable(): void
    {
        DB::table('jobs')->update(['available_at' => time() - 1]);
    }

    private function jobRow(): ?array
    {
        return DB::table('jobs')->orderBy('id')->first();
    }

    private function jobCount(): int
    {
        return DB::table('jobs')->count();
    }

    private function failedCount(): int
    {
        return DB::table('failed_jobs')->count();
    }

    /** @return array{0: int, 1: string} */
    private function command(string $class, array $args = [], array $options = []): array
    {
        ob_start();
        $code = $this->app->make($class)->handle($args, $options);

        return [$code, (string) ob_get_clean()];
    }

    // ---------- push ----------

    public function testPushStoresARowInTheDefaultQueue(): void
    {
        dispatch(new QueueTestJob('a'));

        $row = $this->jobRow();

        $this->assertSame('default', $row['queue']);
        $this->assertEquals(0, $row['attempts']);
        $this->assertNull($row['reserved_at']);
        $this->assertLessThanOrEqual(time(), (int) $row['available_at']);
        $this->assertSame(QueueTestJob::class, json_decode($row['payload'], true)['job']);
        $this->assertSame([], QueueTestRecorder::$log, 'push ne izvršava job');
    }

    public function testStaticDispatchPassesConstructorArguments(): void
    {
        QueueTestJob::dispatch('static');

        $this->assertSame(1, $this->jobCount());

        $this->work();

        $this->assertSame(['ran:static'], QueueTestRecorder::$log);
    }

    public function testQueueFacadeAndSize(): void
    {
        Queue::push(new QueueTestJob());
        Queue::push(new QueueTestJob());
        Queue::push((new QueueTestJob())->onQueue('mail'));

        $this->assertSame(2, Queue::size());
        $this->assertSame(1, Queue::size('mail'));
    }

    public function testJobsGoToTheirOwnQueue(): void
    {
        dispatch((new QueueTestJob('m'))->onQueue('mail'));

        $this->assertSame('mail', $this->jobRow()['queue']);
        $this->assertFalse($this->work(['default']));
        $this->assertTrue($this->work(['mail']));
        $this->assertSame(['ran:m'], QueueTestRecorder::$log);
    }

    public function testWorkerChecksQueuesInPriorityOrder(): void
    {
        dispatch(new QueueTestJob('low'));
        dispatch((new QueueTestJob('high'))->onQueue('high'));

        $this->work(['high', 'default']);
        $this->work(['high', 'default']);

        $this->assertSame(['ran:high', 'ran:low'], QueueTestRecorder::$log);
    }

    public function testJobsRunInFifoOrder(): void
    {
        foreach (['1', '2', '3'] as $value) {
            dispatch(new QueueTestJob($value));
        }

        while ($this->work()) {
        }

        $this->assertSame(['ran:1', 'ran:2', 'ran:3'], QueueTestRecorder::$log);
    }

    public function testDelayedJobWaitsUntilAvailable(): void
    {
        dispatch((new QueueTestJob('later'))->delay(60));
        Queue::later(30, new QueueTestJob('sooner'));

        $rows = DB::table('jobs')->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(time() + 59, (int) $rows[0]['available_at']);
        $this->assertGreaterThanOrEqual(time() + 29, (int) $rows[1]['available_at']);

        $this->assertFalse($this->work());

        $this->makeAvailable();

        $this->assertTrue($this->work());
        $this->assertTrue($this->work());
        $this->assertSame(0, $this->jobCount());
    }

    public function testUnserializableJobIsRejectedOnPush(): void
    {
        $job = new QueueClosureJob();
        $job->callback = fn() => 1;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to serialize job');

        dispatch($job);
    }

    // ---------- worker ----------

    public function testWorkerRunsAndDeletesTheJob(): void
    {
        dispatch(new QueueTestJob('done'));

        $this->assertTrue($this->work());

        $this->assertSame(['ran:done'], QueueTestRecorder::$log);
        $this->assertSame(0, $this->jobCount());
        $this->assertFalse($this->work());
    }

    public function testHandleDependenciesAreAutowired(): void
    {
        dispatch(new QueueDependencyJob());

        $this->work();

        $this->assertSame(['di:' . Dispatcher::class], QueueTestRecorder::$log);
    }

    public function testWorkLoopProcessesEverythingAndStops(): void
    {
        for ($i = 0; $i < 3; $i++) {
            dispatch(new QueueTestJob((string) $i));
        }

        $processed = $this->worker()->work('database', ['default'], ['stop_when_empty' => true, 'sleep' => 0, 'memory' => 0]);

        $this->assertSame(3, $processed);
        $this->assertSame(0, $this->jobCount());
    }

    public function testWorkLoopRespectsMaxJobs(): void
    {
        for ($i = 0; $i < 3; $i++) {
            dispatch(new QueueTestJob((string) $i));
        }

        $processed = $this->worker()->work('database', ['default'], ['max_jobs' => 2, 'sleep' => 0, 'memory' => 0]);

        $this->assertSame(2, $processed);
        $this->assertSame(1, $this->jobCount());
    }

    public function testWorkerReportsProgress(): void
    {
        dispatch(new QueueTestJob());
        dispatch(new QueueOnceJob());

        $events = [];
        $this->worker()->work('database', ['default'], ['stop_when_empty' => true, 'sleep' => 0, 'memory' => 0],
            function (string $status, string $name) use (&$events) {
                $events[] = "$status:" . basename(str_replace('\\', '/', $name));
            });

        $this->assertSame([
            'processing:QueueTestJob', 'processed:QueueTestJob',
            'processing:QueueOnceJob', 'failed:QueueOnceJob',
        ], $events);
    }

    // ---------- reserviranje ----------

    public function testReservedJobIsNotHandedToASecondWorker(): void
    {
        dispatch(new QueueTestJob());
        $driver = $this->app->make(QueueManager::class)->connection('database');

        $first = $driver->pop('default');

        $this->assertNotNull($first);
        $this->assertSame(1, $first->attempts);
        $this->assertNull($driver->pop('default'));
    }

    public function testExpiredReservationIsPickedUpAgain(): void
    {
        dispatch(new QueueTestJob());
        $driver = $this->app->make(QueueManager::class)->connection('database');
        $driver->pop('default');

        DB::table('jobs')->update(['reserved_at' => time() - 1000]);   // retry_after je 90s

        $second = $driver->pop('default');

        $this->assertNotNull($second);
        $this->assertSame(2, $second->attempts);
    }

    public function testJobThatCrashedTooManyTimesFailsWithoutRunning(): void
    {
        dispatch(new QueueFailingJob());
        DB::table('jobs')->update(['attempts' => 3, 'reserved_at' => time() - 1000]);

        $this->work();

        $this->assertSame(0, $this->jobCount());
        $this->assertSame(1, $this->failedCount());
        $this->assertStringContainsString('too many times', DB::table('failed_jobs')->first()['exception']);
        $this->assertNotContains('failed:boom', QueueTestRecorder::$log, 'handle() se nije izvršio');
    }

    // ---------- greške i retry ----------

    public function testFailedJobIsReleasedWithBackoff(): void
    {
        dispatch(new QueueFailingJob());

        $this->assertTrue($this->work());

        $row = $this->jobRow();

        $this->assertEquals(1, $row['attempts']);
        $this->assertNull($row['reserved_at']);
        $this->assertGreaterThanOrEqual(time() + 9, (int) $row['available_at']);
        $this->assertLessThanOrEqual(time() + 11, (int) $row['available_at']);
        $this->assertSame(0, $this->failedCount());
        $this->assertFalse($this->work(), 'backoff još traje');
    }

    public function testBackoffArrayIsUsedPerAttemptAndJobFailsAfterLastTry(): void
    {
        dispatch(new QueueFailingJob());

        $this->work();                         // pokušaj 1 => backoff 10
        $this->makeAvailable();
        $this->work();                         // pokušaj 2 => backoff 60

        $row = $this->jobRow();
        $this->assertEquals(2, $row['attempts']);
        $this->assertGreaterThanOrEqual(time() + 59, (int) $row['available_at']);

        $this->makeAvailable();
        $this->work();                         // pokušaj 3 => kraj

        $this->assertSame(0, $this->jobCount());
        $this->assertSame(1, $this->failedCount());
        $this->assertSame(['failed:boom'], QueueTestRecorder::$log);

        $failed = DB::table('failed_jobs')->first();
        $this->assertSame('database', $failed['connection']);
        $this->assertSame('default', $failed['queue']);
        $this->assertSame(QueueFailingJob::class, json_decode($failed['payload'], true)['job']);
        $this->assertStringStartsWith('RuntimeException: boom', $failed['exception']);
    }

    public function testJobWithSingleTryFailsImmediately(): void
    {
        dispatch(new QueueOnceJob());

        $this->work();

        $this->assertSame(0, $this->jobCount());
        $this->assertSame(1, $this->failedCount());
    }

    public function testZeroTriesMeansRetryForever(): void
    {
        dispatch(new QueueUnlimitedJob());

        for ($i = 0; $i < 6; $i++) {
            $this->makeAvailable();
            $this->work();
        }

        $this->assertSame(1, $this->jobCount());
        $this->assertSame(0, $this->failedCount());
        $this->assertEquals(6, $this->jobRow()['attempts']);
    }

    public function testJobSeesWhichAttemptItIs(): void
    {
        dispatch(new QueueAttemptsJob());

        $this->work();
        $this->work();   // backoff je 0, pa je odmah ponovo raspoloživ

        $this->assertSame(['attempt:1', 'attempt:2'], QueueTestRecorder::$log);
        $this->assertSame(0, $this->jobCount());
        $this->assertSame(0, $this->failedCount());
    }

    public function testCorruptPayloadFailsWithoutRetry(): void
    {
        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => 'garbage', 'attempts' => 0,
            'reserved_at' => null, 'available_at' => time(), 'created_at' => time(),
        ]);

        $this->work();

        $this->assertSame(0, $this->jobCount());
        $this->assertSame(1, $this->failedCount());
    }

    // ---------- modeli ----------

    public function testModelsAreReloadedFreshWhenTheJobRuns(): void
    {
        $user = $this->makeUser(['name' => 'Old']);
        $other = $this->makeUser(['name' => 'Other']);

        dispatch(new QueueModelJob($user, [$other]));

        $payload = json_decode(DB::table('jobs')->first()['payload'], true);
        $this->assertStringNotContainsString('Old', base64_decode($payload['command']), 'u payload ide id, ne podaci');

        DB::table('users')->where('id', $user->id)->update(['name' => 'New']);

        $this->work();

        $this->assertSame(['user:New', 'others:Other'], QueueTestRecorder::$log);
    }

    public function testJobWithDeletedModelFailsImmediately(): void
    {
        $user = $this->makeUser();
        dispatch(new QueueModelJob($user));

        $user->delete();

        $this->work();

        $this->assertSame(0, $this->jobCount());
        $this->assertSame(1, $this->failedCount());
        $this->assertStringContainsString('no longer exists', DB::table('failed_jobs')->first()['exception']);
    }

    public function testUnsavedModelCannotBeQueued(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('unsaved');

        dispatch(new QueueModelJob(new User(['name' => 'x', 'email' => 'x@test.dev'])));
    }

    // ---------- sync driver ----------

    public function testSyncDriverRunsImmediately(): void
    {
        $this->app->make(Config::class)->set('queue.default', 'sync');

        dispatch(new QueueTestJob('now'));

        $this->assertSame(['ran:now'], QueueTestRecorder::$log);
        $this->assertSame(0, $this->jobCount());
    }

    public function testSyncDriverCallsFailedHookAndRethrows(): void
    {
        $this->app->make(Config::class)->set('queue.default', 'sync');

        try {
            dispatch(new QueueFailingJob());
            $this->fail('Expected exception');
        } catch (RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertSame(['failed:boom'], QueueTestRecorder::$log);
    }

    public function testUnknownConnectionThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        dispatch((new QueueTestJob())->onConnection('nope'));
    }

    // ---------- listeneri u redu ----------

    public function testShouldQueueListenerIsQueuedInsteadOfRun(): void
    {
        $this->app->make(Dispatcher::class)->forget(UserRegistered::class);   // bez SendWelcomeEmail iz config/events.php
        $this->app->make(Dispatcher::class)->listen(UserRegistered::class, QueueTestListener::class);
        $user = $this->makeUser(['email' => 'listener@test.dev']);

        event(new UserRegistered($user));

        $this->assertSame([], QueueTestRecorder::$log);

        $row = $this->jobRow();
        $this->assertSame('listeners', $row['queue'], 'queue iz svojstva listenera');
        $this->assertSame(CallQueuedListener::class, json_decode($row['payload'], true)['job']);
        $this->assertSame(2, json_decode($row['payload'], true)['tries'], 'tries iz svojstva listenera');

        $this->work(['listeners']);

        $this->assertSame(['listener:listener@test.dev'], QueueTestRecorder::$log);
        $this->assertSame(0, $this->jobCount());
    }

    public function testQueuedListenerFailsForGoodAfterAllTries(): void
    {
        $mail = $this->fakeMail();
        $mail->failWith = new RuntimeException('smtp down');

        $user = $this->makeUser();
        event(new UserRegistered($user));

        $this->work();                 // pokušaj 1 (backoff [10, 60])
        $this->makeAvailable();
        $this->work();                 // pokušaj 2
        $this->makeAvailable();
        $this->work();                 // pokušaj 3 => failed

        $this->assertSame(1, $this->failedCount());
        $this->assertSame(0, $this->jobCount());
        $this->assertSame([], $mail->sent);
        $this->assertStringContainsString('smtp down', DB::table('failed_jobs')->first()['exception']);
    }

    public function testSyncDriverRunsQueuedListenersImmediately(): void
    {
        $this->app->make(Config::class)->set('queue.default', 'sync');
        $this->app->make(Dispatcher::class)->forget(UserRegistered::class);
        $this->app->make(Dispatcher::class)->listen(UserRegistered::class, QueueTestListener::class);

        event(new UserRegistered($this->makeUser(['email' => 'sync@test.dev'])));

        $this->assertSame(['listener:sync@test.dev'], QueueTestRecorder::$log);
    }

    // ---------- registracija kroz red ----------

    private function register(string $email): void
    {
        $this->post('/register', [
            'name'                  => 'Queue Person',
            'email'                 => $email,
            'password'              => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect('/dashboard');
    }

    public function testRegistrationQueuesTheWelcomeMail(): void
    {
        $mail = $this->fakeMail();

        $this->register('queue@test.dev');

        $this->assertSame(1, $this->jobCount());
        $this->assertSame([], $mail->sent, 'mail se šalje tek kad worker obradi job');

        $this->work();

        $mail->assertSent(WelcomeMail::class, 'queue@test.dev');
        $this->assertSame(0, $this->jobCount());
    }

    public function testRegistrationSucceedsAndMailIsRetriedWhenSmtpIsDown(): void
    {
        $mail = $this->fakeMail();
        $mail->failWith = new RuntimeException('smtp down');

        $this->register('retry@test.dev');
        $this->assertNotNull(User::where('email', 'retry@test.dev')->first());

        $this->work();

        $this->assertSame(1, $this->jobCount(), 'job čeka sljedeći pokušaj');
        $this->assertEquals(1, $this->jobRow()['attempts']);
        $this->assertSame([], $mail->sent);

        $mail->failWith = null;
        $this->makeAvailable();
        $this->work();

        $mail->assertSent(WelcomeMail::class, 'retry@test.dev');
        $this->assertSame(0, $this->jobCount());
        $this->assertSame(0, $this->failedCount());
    }

    // ---------- restart ----------

    public function testWorkerExitsAfterQueueRestartSignal(): void
    {
        dispatch(new QueueRestartingJob());
        dispatch(new QueueTestJob('after-restart'));

        // max_time je samo sigurnosna kočnica da test ne visi ako signal ne radi
        $processed = $this->worker()->work('database', ['default'], ['sleep' => 0, 'memory' => 0, 'max_time' => 5]);

        $this->assertSame(1, $processed, 'worker je izašao nakon joba koji je poslao signal');
        $this->assertSame(1, $this->jobCount(), 'drugi job čeka novi worker');
        $this->assertNotContains('ran:after-restart', QueueTestRecorder::$log);
    }

    // ---------- fake ----------

    public function testFakeQueueRecordsWithoutRunning(): void
    {
        $fake = $this->fakeQueue();

        dispatch(new QueueTestJob('fake'));
        dispatch((new QueueOnceJob())->onQueue('slow'));

        $fake->assertPushed(QueueTestJob::class, fn(QueueTestJob $j) => $j->value === 'fake')
            ->assertPushedOn('slow', QueueOnceJob::class)
            ->assertPushedTimes(QueueTestJob::class, 1)
            ->assertNotPushed(QueueFailingJob::class);

        $this->assertSame([], QueueTestRecorder::$log);
        $this->assertSame(0, $this->jobCount());
    }

    public function testFakeQueueCapturesQueuedListenersOnRegistration(): void
    {
        $fake = $this->fakeQueue();
        $this->fakeMail();

        $this->register('fake@test.dev');

        $fake->assertPushed(CallQueuedListener::class, fn(CallQueuedListener $j) => $j->class === SendWelcomeEmail::class);
    }

    // ---------- komande ----------

    private function failOne(): int
    {
        dispatch(new QueueOnceJob());
        $this->work();

        return (int) DB::table('failed_jobs')->first()['id'];
    }

    public function testQueueFailedListsFailures(): void
    {
        $this->assertStringContainsString('No failed jobs', $this->command(QueueFailedCommand::class)[1]);

        $id = $this->failOne();

        [$code, $out] = $this->command(QueueFailedCommand::class);

        $this->assertSame(0, $code);
        $this->assertStringContainsString("#$id", $out);
        $this->assertStringContainsString(QueueOnceJob::class, $out);
        $this->assertStringContainsString('once', $out);
    }

    public function testQueueRetryPutsFailedJobBack(): void
    {
        $id = $this->failOne();

        [$code, $out] = $this->command(QueueRetryCommand::class, [(string) $id]);

        $this->assertSame(0, $code);
        $this->assertStringContainsString("Retrying #$id", $out);
        $this->assertSame(0, $this->failedCount());
        $this->assertSame(1, $this->jobCount());
        $this->assertEquals(0, $this->jobRow()['attempts'], 'broj pokušaja kreće ispočetka');
    }

    public function testQueueRetryAll(): void
    {
        $this->failOne();
        $this->failOne();

        $this->command(QueueRetryCommand::class, ['all']);

        $this->assertSame(0, $this->failedCount());
        $this->assertSame(2, $this->jobCount());
    }

    public function testQueueRetryWithUnknownIdDoesNothing(): void
    {
        [$code, $out] = $this->command(QueueRetryCommand::class, ['9999']);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('No matching', $out);
    }

    public function testQueueForgetAndFlush(): void
    {
        $id = $this->failOne();
        $this->failOne();

        $this->assertSame(0, $this->command(QueueForgetCommand::class, [(string) $id])[0]);
        $this->assertSame(1, $this->failedCount());

        $this->command(QueueFlushCommand::class);
        $this->assertSame(0, $this->failedCount());
    }

    public function testQueueClearOnlyTouchesThatQueue(): void
    {
        dispatch(new QueueTestJob());
        dispatch(new QueueTestJob());
        dispatch((new QueueTestJob())->onQueue('mail'));

        [, $out] = $this->command(QueueClearCommand::class, [], ['queue' => 'default']);

        $this->assertStringContainsString('Cleared 2', $out);
        $this->assertSame(1, $this->jobCount());
    }

    public function testQueueWorkCommandProcessesAndStops(): void
    {
        dispatch(new QueueTestJob('cmd'));
        dispatch(new QueueOnceJob());

        [$code, $out] = $this->command(QueueWorkCommand::class, [], ['stop-when-empty' => true, 'sleep' => '0', 'memory' => '0']);

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Processing: ' . QueueTestJob::class, $out);
        $this->assertStringContainsString('Processed:  ' . QueueTestJob::class, $out);
        $this->assertStringContainsString('Processed 2 job(s).', $out);
        $this->assertSame(['ran:cmd'], QueueTestRecorder::$log);
        $this->assertSame(1, $this->failedCount());
    }

    public function testQueueWorkOnceHandlesExactlyOneJob(): void
    {
        dispatch(new QueueTestJob('1'));
        dispatch(new QueueTestJob('2'));

        $this->command(QueueWorkCommand::class, [], ['once' => true, 'memory' => '0']);

        $this->assertSame(['ran:1'], QueueTestRecorder::$log);
        $this->assertSame(1, $this->jobCount());
    }
}
