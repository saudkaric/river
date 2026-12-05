<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Session\Session;

class SessionTest extends TestCase
{
    private function session(): Session
    {
        $session = new Session(sys_get_temp_dir() . '/river-session-unused', false, 7200, 'array');
        $session->start();

        return $session;
    }

    public function testPutGetHasForget(): void
    {
        $session = $this->session();

        $this->assertFalse($session->has('name'));
        $this->assertSame('fallback', $session->get('name', 'fallback'));

        $session->put('name', 'Saud');

        $this->assertTrue($session->has('name'));
        $this->assertSame('Saud', $session->get('name'));

        $session->forget('name');

        $this->assertFalse($session->has('name'));
    }

    public function testPullReturnsAndRemoves(): void
    {
        $session = $this->session();
        $session->put('once', 'value');

        $this->assertSame('value', $session->pull('once'));
        $this->assertNull($session->get('once'));
        $this->assertSame('default', $session->pull('once', 'default'));
    }

    public function testTokenIsGeneratedAndStable(): void
    {
        $session = $this->session();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}$/', $session->token());
        $this->assertSame($session->token(), $session->token());
    }

    public function testFlashLivesForExactlyOneNextRequest(): void
    {
        $session = $this->session();
        $session->flash('status', 'saved');

        $this->assertSame('saved', $session->get('status'));   // isti request

        $session->nextRequest();
        $this->assertSame('saved', $session->get('status'));   // sljedeći request

        $session->nextRequest();
        $this->assertNull($session->get('status'));            // nakon toga nestaje
    }

    public function testPutIsNotAgedLikeFlash(): void
    {
        $session = $this->session();
        $session->put('permanent', 'yes');

        $session->nextRequest();
        $session->nextRequest();

        $this->assertSame('yes', $session->get('permanent'));
    }

    public function testInvalidateClearsDataAndRotatesToken(): void
    {
        $session = $this->session();
        $session->put('_auth_id', 5);
        $oldToken = $session->token();

        $session->invalidate();

        $this->assertFalse($session->has('_auth_id'));
        $this->assertNotSame($oldToken, $session->token());
    }

    public function testRegenerateKeepsData(): void
    {
        $session = $this->session();
        $session->put('a', 1);

        $session->regenerate();

        $this->assertSame(1, $session->get('a'));
    }

    public function testArrayDriverDoesNotTouchPhpSessions(): void
    {
        $session = $this->session();
        $session->put('a', 1);

        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertArrayNotHasKey('a', $_SESSION ?? []);
    }

    public function testInstancesAreIsolated(): void
    {
        $first = $this->session();
        $second = $this->session();

        $first->put('a', 1);

        $this->assertNull($second->get('a'));
    }
}
