<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Http\Request;
use River\Core\Testing\Upload;
use River\Core\Validation\ValidationException;

class RequestFilesTest extends TestCase
{
    public function testFileAccessors(): void
    {
        $avatar = Upload::image('me.png');
        $a = Upload::text('a.txt');
        $b = Upload::text('b.txt');

        $request = new Request('POST', '/x', [], ['name' => 'Saud'], [], [], ['avatar' => $avatar, 'docs' => [$a, $b]]);

        $this->assertSame($avatar, $request->file('avatar'));
        $this->assertTrue($request->hasFile('avatar'));
        $this->assertSame($a, $request->file('docs'), 'za nizove prvi fajl');
        $this->assertSame([$a, $b], $request->files('docs'));
        $this->assertSame([$avatar], $request->files('avatar'));
        $this->assertNull($request->file('nothing'));
        $this->assertFalse($request->hasFile('nothing'));
        $this->assertSame([], $request->files('nothing'));
        $this->assertSame(['avatar' => $avatar, 'docs' => [$a, $b]], $request->allFiles());
    }

    public function testFilesAreNotMixedIntoInput(): void
    {
        $request = new Request('POST', '/x', [], ['name' => 'Saud'], [], [], ['avatar' => Upload::image()]);

        $this->assertSame(['name' => 'Saud'], $request->all());
        $this->assertFalse($request->has('avatar'));
    }

    public function testValidateSeesFiles(): void
    {
        $request = new Request('POST', '/x', [], ['title' => 'Hi'], [], [], ['avatar' => Upload::image()]);

        $validated = $request->validate(['title' => 'required', 'avatar' => 'required|image']);

        $this->assertSame('Hi', $validated['title']);
        $this->assertSame('png', $validated['avatar']->extension());
    }

    public function testValidateFailsForMissingFile(): void
    {
        $request = new Request('POST', '/x', [], [], []);

        try {
            $request->validate(['avatar' => 'required|image']);
            $this->fail('Expected ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('avatar', $e->errors());
        }
    }

    public function testIniBytes(): void
    {
        $this->assertSame(8 * 1024 * 1024, Request::iniBytes('8M'));
        $this->assertSame(2 * 1024 ** 3, Request::iniBytes('2G'));
        $this->assertSame(512 * 1024, Request::iniBytes('512K'));
        $this->assertSame(1024, Request::iniBytes('1024'));
        $this->assertSame(8 * 1024 * 1024, Request::iniBytes(' 8m '));
        $this->assertSame(0, Request::iniBytes('-1'), 'bez ograničenja');
        $this->assertSame(0, Request::iniBytes('0'));
        $this->assertSame(0, Request::iniBytes(''));
        $this->assertSame(0, Request::iniBytes('lots'));
    }
}
