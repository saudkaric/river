<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\UserRegistered;
use App\Models\User;
use River\Core\Database\DB;
use River\Core\Events\Dispatcher;
use River\Core\Events\Event;
use Tests\TestCase;

class ModelEventsObserver
{
    public static array $calls = [];

    public function creating(User $user): void { self::$calls[] = 'creating:' . $user->email; }
    public function created(User $user): void  { self::$calls[] = 'created:' . $user->email; }
    public function updated(User $user): void  { self::$calls[] = 'updated:' . $user->name; }
    public function deleted(User $user): void  { self::$calls[] = 'deleted:' . $user->email; }
    public function helper(): void             { self::$calls[] = 'never'; }   // nije event
}

class ModelEventsTest extends TestCase
{
    protected bool $useDatabase = true;

    /** @var string[] */
    private array $log = [];

    private function recordAll(): void
    {
        foreach (['saving', 'saved', 'creating', 'created', 'updating', 'updated', 'deleting', 'deleted'] as $event) {
            User::registerModelEvent($event, function () use ($event) {
                $this->log[] = $event;
            });
        }
    }

    // ---------- redoslijed ----------

    public function testCreateFiresEventsInOrder(): void
    {
        $this->recordAll();

        $this->makeUser();

        $this->assertSame(['saving', 'creating', 'created', 'saved'], $this->log);
    }

    public function testUpdateFiresEventsInOrder(): void
    {
        $user = $this->makeUser();
        $this->recordAll();

        $user->name = 'Changed';
        $user->save();

        $this->assertSame(['saving', 'updating', 'updated', 'saved'], $this->log);
    }

    public function testSaveWithoutChangesFiresOnlySavingAndSaved(): void
    {
        $user = $this->makeUser();
        $this->recordAll();

        $user->save();

        $this->assertSame(['saving', 'saved'], $this->log);
    }

    public function testDeleteFiresEventsInOrder(): void
    {
        $user = $this->makeUser();
        $this->recordAll();

        $user->delete();

        $this->assertSame(['deleting', 'deleted'], $this->log);
    }

    public function testListenerReceivesTheModel(): void
    {
        $received = null;
        User::created(function (User $user) use (&$received) {
            $received = $user;
        });

        $user = $this->makeUser(['email' => 'model@test.dev']);

        $this->assertSame($user, $received);
        $this->assertSame('model@test.dev', $received->email);
    }

    public function testCreatedRunsAfterTheRowExists(): void
    {
        $found = null;
        User::created(function (User $user) use (&$found) {
            $found = User::find($user->id);
        });

        $this->makeUser();

        $this->assertNotNull($found);
    }

    // ---------- otkazivanje ----------

    public function testCreatingReturningFalseCancelsInsert(): void
    {
        User::creating(fn(User $user) => $user->email === 'blocked@test.dev' ? false : null);

        $user = new User(['name' => 'Blocked', 'email' => 'blocked@test.dev']);

        $this->assertFalse($user->save());
        $this->assertSame(0, DB::table('users')->where('email', 'blocked@test.dev')->count());
    }

    public function testCancelledCreateDoesNotFireCreatedOrSaved(): void
    {
        User::creating(fn() => false);
        User::created(fn() => $this->log[] = 'created');
        User::saved(fn() => $this->log[] = 'saved');

        (new User(['name' => 'x', 'email' => 'x@test.dev']))->save();

        $this->assertSame([], $this->log);
    }

    public function testUpdatingReturningFalseCancelsUpdate(): void
    {
        $user = $this->makeUser(['name' => 'Original']);

        User::updating(fn() => false);

        $user->name = 'Changed';

        $this->assertFalse($user->save());
        $this->assertSame('Original', User::find($user->id)->name);
    }

    public function testSavingReturningFalseCancelsEverything(): void
    {
        User::saving(fn() => false);

        $this->assertFalse((new User(['name' => 'x', 'email' => 'saving@test.dev']))->save());
        $this->assertSame(0, DB::table('users')->where('email', 'saving@test.dev')->count());
    }

    public function testDeletingReturningFalseKeepsTheRow(): void
    {
        $user = $this->makeUser();
        User::deleting(fn() => false);
        User::deleted(fn() => $this->log[] = 'deleted');

        $this->assertFalse($user->delete());
        $this->assertNotNull(User::find($user->id));
        $this->assertSame([], $this->log);
    }

    public function testFalseStopsLaterListenersOfTheSameEvent(): void
    {
        User::creating(fn() => false);
        User::creating(fn() => $this->log[] = 'second');

        (new User(['name' => 'x', 'email' => 'stop@test.dev']))->save();

        $this->assertSame([], $this->log);
    }

    // ---------- izmjena podataka u listenerima ----------

    public function testCreatingListenerCanSetAttributes(): void
    {
        User::creating(function (User $user) {
            $user->name = strtoupper($user->name);
        });

        $user = $this->makeUser(['name' => 'saud']);

        $this->assertSame('SAUD', User::find($user->id)->name);
    }

    public function testUpdatingListenerChangesArePersisted(): void
    {
        $user = $this->makeUser(['name' => 'one']);

        User::updating(function (User $user) {
            $user->name = trim($user->name) . '!';
        });

        $user->email = 'trigger@test.dev';
        $user->save();

        $this->assertSame('one!', User::find($user->id)->name);
    }

    public function testUpdatedListenerSeesWhatChanged(): void
    {
        $user = $this->makeUser(['name' => 'Before']);

        $changes = null;
        $wasName = $wasEmail = null;
        User::updated(function (User $user) use (&$changes, &$wasName, &$wasEmail) {
            $changes = $user->getChanges();
            $wasName = $user->wasChanged('name');
            $wasEmail = $user->wasChanged('email');
        });

        $user->name = 'After';
        $user->save();

        $this->assertArrayHasKey('name', $changes);
        $this->assertSame('After', $changes['name']);
        $this->assertTrue($wasName);
        $this->assertFalse($wasEmail);
        $this->assertSame([], $user->getDirty());
    }

    // ---------- observer i wildcard ----------

    public function testObserverMethodsAreRegisteredByName(): void
    {
        ModelEventsObserver::$calls = [];
        User::observe(new ModelEventsObserver());

        $user = $this->makeUser(['name' => 'Obs', 'email' => 'obs@test.dev']);
        $user->name = 'Obs2';
        $user->save();
        $user->delete();

        $this->assertSame(
            ['creating:obs@test.dev', 'created:obs@test.dev', 'updated:Obs2', 'deleted:obs@test.dev'],
            ModelEventsObserver::$calls
        );
    }

    public function testObserverCanBePassedAsClassName(): void
    {
        ModelEventsObserver::$calls = [];
        User::observe(ModelEventsObserver::class);

        $this->makeUser(['email' => 'cls@test.dev']);

        $this->assertContains('created:cls@test.dev', ModelEventsObserver::$calls);
    }

    public function testWildcardCanListenToAllModelEvents(): void
    {
        Event::listen('model.*', function (string $event) {
            $this->log[] = $event;
        });

        $user = $this->makeUser();
        $user->delete();

        $this->assertContains(User::modelEventName('created'), $this->log);
        $this->assertContains(User::modelEventName('deleted'), $this->log);
    }

    public function testEventsOfOtherModelsDoNotLeak(): void
    {
        $fired = false;
        \App\Models\Post::created(function () use (&$fired) { $fired = true; });

        $this->makeUser();

        $this->assertFalse($fired);
    }

    // ---------- bulk i fake ----------

    public function testBulkQueryUpdateDoesNotFireModelEvents(): void
    {
        $user = $this->makeUser();
        $this->recordAll();

        User::where('id', $user->id)->update(['name' => 'Bulk']);

        $this->assertSame([], $this->log);
        $this->assertSame('Bulk', User::find($user->id)->name);
    }

    public function testFakeEventsCapturesModelEvents(): void
    {
        $fake = $this->fakeEvents();

        $this->makeUser();

        $fake->assertDispatched(User::modelEventName('created'))
            ->assertDispatchedTimes(User::modelEventName('saved'), 1);
    }

    // ---------- konfiguracija ----------

    public function testListenersFromConfigAreRegistered(): void
    {
        $this->assertTrue($this->app->make(Dispatcher::class)->hasListeners(UserRegistered::class));
    }
}
