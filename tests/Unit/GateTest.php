<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Auth\AuthorizationException;
use River\Core\Auth\Gate;
use River\Core\Container\Container;
use River\Core\Exceptions\HttpException;
use Tests\Support\GatePost;
use Tests\Support\GatePostPolicy;

class GateTest extends TestCase
{
    private ?object $current = null;

    private function gate(): Gate
    {
        return new Gate(new Container(), fn() => $this->current);
    }

    private function user(int $id, bool $admin = false): object
    {
        return (object) ['id' => $id, 'admin' => $admin];
    }

    // ---------- closures ----------

    public function testDefinedAbilities(): void
    {
        $gate = $this->gate()->define('is-admin', fn($user) => $user->admin);

        $this->current = $this->user(1, true);
        $this->assertTrue($gate->check('is-admin'));
        $this->assertTrue($gate->allows('is-admin'));
        $this->assertFalse($gate->denies('is-admin'));

        $this->current = $this->user(2);
        $this->assertFalse($gate->check('is-admin'));
        $this->assertTrue($gate->denies('is-admin'));
    }

    public function testAbilityReceivesArguments(): void
    {
        $gate = $this->gate()->define('edit', fn($user, GatePost $post) => $post->user_id === $user->id);

        $this->current = $this->user(5);

        $this->assertTrue($gate->check('edit', new GatePost(5)));
        $this->assertFalse($gate->check('edit', new GatePost(6)));
    }

    public function testUnknownAbilityIsDenied(): void
    {
        $this->current = $this->user(1);

        $this->assertFalse($this->gate()->check('nothing-defined'));
        $this->assertFalse($this->gate()->check('nothing', new GatePost()), 'nema ni policyja za argument bez klase');
        $this->assertFalse($this->gate()->check('nothing', 'a string'));
    }

    public function testHas(): void
    {
        $gate = $this->gate()->define('x', fn() => true);

        $this->assertTrue($gate->has('x'));
        $this->assertFalse($gate->has('y'));
    }

    public function testResultIsCastToBool(): void
    {
        $gate = $this->gate()->define('truthy', fn($u) => 'yes')->define('falsy', fn($u) => 0);
        $this->current = $this->user(1);

        $this->assertTrue($gate->check('truthy'));
        $this->assertFalse($gate->check('falsy'));
    }

    // ---------- gosti ----------

    public function testGuestsAreDeniedUnlessTheCheckAcceptsNull(): void
    {
        $gate = $this->gate()
            ->define('needs-user', fn($user) => true)
            ->define('typed', fn(object $user) => true)
            ->define('open', fn(?object $user) => true)
            ->define('no-params', fn() => true);

        $this->current = null;

        $this->assertFalse($gate->check('needs-user'));
        $this->assertFalse($gate->check('typed'));
        $this->assertTrue($gate->check('open'));
        $this->assertFalse($gate->check('no-params'));
    }

    // ---------- policy ----------

    public function testPolicyIsFoundByNameConvention(): void
    {
        $gate = $this->gate();
        $this->current = $this->user(1);

        $this->assertTrue($gate->check('update', new GatePost(1)));
        $this->assertFalse($gate->check('update', new GatePost(2)));
    }

    public function testPolicyCanBeRegisteredExplicitly(): void
    {
        $gate = $this->gate()->policy(\stdClass::class, GatePostPolicy::class);
        $this->current = $this->user(1);

        $this->assertTrue($gate->check('viewAny', new \stdClass()));
    }

    public function testRegisteredPolicyAlsoCoversSubclasses(): void
    {
        $sub = new class extends GatePost {};
        $gate = $this->gate()->policy(GatePost::class, GatePostPolicy::class);
        $this->current = $this->user(1);

        $this->assertTrue($gate->check('update', new $sub(1)));
    }

    public function testClassStringChecksSkipTheModelArgument(): void
    {
        $gate = $this->gate();
        $this->current = $this->user(3);

        $this->assertTrue($gate->check('create', GatePost::class));
        $this->assertTrue($gate->check('view-any', GatePost::class), 'kebab-case se mapira na camelCase metodu');
        $this->assertTrue($gate->check('view_any', GatePost::class));

        $this->current = $this->user(0);
        $this->assertFalse($gate->check('create', GatePost::class));
    }

    public function testMissingAndPrivatePolicyMethodsAreDenied(): void
    {
        $gate = $this->gate();
        $this->current = $this->user(1);

        $this->assertFalse($gate->check('delete', new GatePost(1)), 'metoda ne postoji');
        $this->assertFalse($gate->check('secret', new GatePost(1)), 'privatna metoda');
    }

    public function testPolicyBeforeCanDecideEverything(): void
    {
        $gate = $this->gate();

        $this->current = $this->user(99, true);
        $this->assertTrue($gate->check('update', new GatePost(1)), 'admin');
        $this->assertTrue($gate->check('delete', new GatePost(1)), 'admin smije i ono čega nema u policyju');

        $this->current = $this->user(99);
        $this->assertFalse($gate->check('update', new GatePost(1)));
    }

    public function testPolicyMethodMayAcceptGuests(): void
    {
        $gate = $this->gate();
        $this->current = null;

        $this->assertTrue($gate->check('view', new GatePost(1, true)));
        $this->assertFalse($gate->check('view', new GatePost(1, false)));
        $this->assertFalse($gate->check('update', new GatePost(1)), 'update traži korisnika');
    }

    // ---------- before ----------

    public function testGlobalBeforeOverridesAndFallsThrough(): void
    {
        $gate = $this->gate()
            ->define('thing', fn($u) => false)
            ->before(fn($user, $ability) => $user?->admin ? true : null);

        $this->current = $this->user(1, true);
        $this->assertTrue($gate->check('thing'));

        $this->current = $this->user(2);
        $this->assertFalse($gate->check('thing'));
    }

    public function testBeforeCanDenyEverything(): void
    {
        $gate = $this->gate()->define('thing', fn($u) => true)->before(fn($u, $ability) => $ability === 'thing' ? false : null);
        $this->current = $this->user(1);

        $this->assertFalse($gate->check('thing'));
    }

    // ---------- authorize, forUser, all/any ----------

    public function testAuthorizeThrowsA403(): void
    {
        $gate = $this->gate()->define('no', fn($u) => false);
        $this->current = $this->user(1);

        try {
            $gate->authorize('no');
            $this->fail('Expected AuthorizationException.');
        } catch (AuthorizationException $e) {
            $this->assertInstanceOf(HttpException::class, $e);
            $this->assertSame(403, $e->status());
            $this->assertSame('This action is unauthorized.', $e->getMessage());
        }
    }

    public function testAuthorizeDoesNothingWhenAllowed(): void
    {
        $gate = $this->gate()->define('yes', fn($u) => true);
        $this->current = $this->user(1);

        $gate->authorize('yes');
        $this->addToAssertionCount(1);
    }

    public function testForUserChecksSomeoneElseWithoutChangingTheGate(): void
    {
        $gate = $this->gate();
        $this->current = $this->user(1);
        $post = new GatePost(2);

        $this->assertFalse($gate->check('update', $post));
        $this->assertTrue($gate->forUser($this->user(2))->check('update', $post));
        $this->assertFalse($gate->forUser(null)->check('update', $post));
        $this->assertFalse($gate->check('update', $post), 'originalni gate je nepromijenjen');
        $this->assertSame($this->current, $gate->user());
    }

    public function testAllAndAny(): void
    {
        $gate = $this->gate()->define('a', fn($u) => true)->define('b', fn($u) => false);
        $this->current = $this->user(1);

        $this->assertTrue($gate->all(['a']));
        $this->assertFalse($gate->all(['a', 'b']));
        $this->assertTrue($gate->any(['a', 'b']));
        $this->assertFalse($gate->any(['b', 'nope']));
        $this->assertTrue($gate->all([]));
        $this->assertFalse($gate->any([]));
    }

    public function testPolicyIsBuiltByTheContainer(): void
    {
        GatePostPolicy::$made = 0;
        $this->current = $this->user(1);

        $this->gate()->check('update', new GatePost(1));

        $this->assertSame(1, GatePostPolicy::$made);
    }
}
