<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Auth\Gate;
use River\Core\View\View;
use Tests\Support\GatePost;
use Tests\TestCase;

class GateIntegrationTest extends TestCase
{
    protected bool $useDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();

        gate()->define('see-secret', fn($user) => $user->email === 'boss@example.com');
        gate()->policy(GatePost::class, \Tests\Support\GatePostPolicy::class);

        $this->app->router()->get('/secret', function () {
            authorize('see-secret');

            return 'the secret';
        });
    }

    public function testGateIsASingletonThatKnowsTheLoggedInUser(): void
    {
        $this->assertTrue(gate() === $this->app->make(Gate::class));

        $this->assertFalse(can('see-secret'), 'gost');

        $this->loginAs($this->makeUser(['email' => 'boss@example.com']));

        $this->assertTrue(can('see-secret'));
        $this->assertTrue(can('update', new GatePost(auth()->id())));
        $this->assertFalse(can('update', new GatePost(auth()->id() + 1)));
    }

    public function testAuthorizeInAControllerBecomes403(): void
    {
        $this->loginAs($this->makeUser(['email' => 'someone@example.com']));
        $this->get('/secret')->assertStatus(403);

        $this->loginAs($this->makeUser(['email' => 'boss@example.com']));
        $this->get('/secret')->assertOk()->assertSee('the secret');
    }

    public function testBladeCanAndCannotDirectives(): void
    {
        $this->loginAs($this->makeUser(['email' => 'boss@example.com']));

        $html = $this->render(<<<'BLADE'
@can('see-secret')
yes
@endcan
@cannot('see-secret')
no
@endcannot
@can('update', $mine)
mine
@else
not mine
@endcan
@cannot('update', $theirs)
nope
@endcannot
BLADE, ['mine' => new GatePost(auth()->id()), 'theirs' => new GatePost(auth()->id() + 1)]);

        $this->assertStringContainsString('yes', $html);
        $this->assertStringNotContainsString('no' . "\n", $html);
        $this->assertStringContainsString('mine', $html);
        $this->assertStringNotContainsString('not mine', $html);
        $this->assertStringContainsString('nope', $html);
    }

    private function render(string $template, array $data): string
    {
        $dir = sys_get_temp_dir() . '/river-gate-' . uniqid();
        mkdir($dir . '/views', 0777, true);
        file_put_contents($dir . '/views/t.blade.php', $template);

        try {
            return (new View($dir . '/views', $dir . '/cache'))->render('t', $data);
        } finally {
            foreach (array_merge(glob($dir . '/views/*') ?: [], glob($dir . '/cache/*') ?: []) as $f) {
                unlink($f);
            }
            @rmdir($dir . '/views');
            @rmdir($dir . '/cache');
            @rmdir($dir);
        }
    }
}
