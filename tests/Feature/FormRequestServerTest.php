<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Requests\StoreUserRequest;
use River\Core\Http\Request;
use Tests\TestCase;

class FormRequestServerTest extends TestCase
{
    public function testFormRequestKeepsTheServerArrayAndClientIp(): void
    {
        $request = new Request('POST', '/admin/users', [], ['name' => 'x'], [], ['REMOTE_ADDR' => '203.0.113.9']);

        $form = StoreUserRequest::createFrom($request);

        $this->assertSame('203.0.113.9', $form->ip());
        $this->assertSame(['REMOTE_ADDR' => '203.0.113.9'], $form->server());
    }
}
