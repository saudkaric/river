<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Filesystem\Storage;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Testing\Upload;
use Tests\Support\AvatarRequest;
use Tests\TestCase;

class FileUploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $router = $this->app->router();

        $router->post('/avatar', function (AvatarRequest $request) {
            $file = $request->validated()['avatar'];

            return Response::json([
                'path' => $file->store('avatars', 'public'),
                'name' => $file->clientName(),
                'mime' => $file->mimeType(),
                'size' => $file->size(),
                'title' => $request->input('title'),
            ]);
        });

        $router->post('/docs', function (Request $request) {
            $request->validate(['docs' => 'required|array', 'docs.*' => 'file|max:10']);

            return Response::json(['stored' => array_map(fn($f) => $f->store('docs'), $request->files('docs'))]);
        });

        $router->get('/download', function () {
            Storage::put('secret/report.txt', 'top secret');

            return Response::file(Storage::disk()->path('secret/report.txt'), 'rep"ort\\čćž.txt', 'text/plain');
        });
    }

    public function testUploadingAnImageStoresItUnderARandomName(): void
    {
        $response = $this->postJson('/avatar', ['title' => 'Hello', 'avatar' => Upload::image('my holiday.jpg')]);

        $response->assertOk();
        $path = $response->json('path');

        $this->assertMatchesRegularExpression('#^avatars/[a-f0-9]{40}\.png$#', $path, 'ekstenzija prema sadržaju, ime slučajno');
        $this->assertTrue(Storage::disk('public')->exists($path));
        $this->assertFalse(Storage::disk('local')->exists($path), 'nije završilo na privatnom disku');
        $this->assertSame('my holiday.jpg', $response->json('name'));
        $this->assertSame('image/png', $response->json('mime'));
        $this->assertSame('Hello', $response->json('title'));
        $this->assertStringStartsWith('/storage/avatars/', Storage::disk('public')->url($path));
    }

    public function testValidationRejectsWrongTypeAndTooLargeFiles(): void
    {
        $this->postJson('/avatar', ['avatar' => Upload::pdf()])->assertStatus(422);
        $this->postJson('/avatar', ['avatar' => Upload::text('image.png', 'not really')])->assertStatus(422);
        $this->postJson('/avatar', ['avatar' => Upload::image('big.png', 101)])->assertStatus(422);
        $this->postJson('/avatar', [])->assertStatus(422);

        $this->assertSame([], Storage::disk('public')->files('avatars'));
    }

    public function testErrorsAreReportedUnderTheFieldName(): void
    {
        $response = $this->postJson('/avatar', ['avatar' => Upload::pdf()]);

        $this->assertArrayHasKey('avatar', $response->json('errors'));
    }

    public function testMultipleFiles(): void
    {
        $response = $this->postJson('/docs', ['docs' => [Upload::text('a.txt', 'a'), Upload::text('b.txt', 'b')]]);

        $response->assertOk();
        $this->assertCount(2, $response->json('stored'));

        foreach ($response->json('stored') as $path) {
            $this->assertTrue(Storage::exists($path));
        }
    }

    public function testResponseFileSendsSafeHeaders(): void
    {
        $response = $this->get('/download');

        $response->assertOk();
        $this->assertSame('top secret', $response->content());
        $this->assertSame('text/plain', $response->header('Content-Type'));
        $this->assertSame('nosniff', $response->header('X-Content-Type-Options'));
        $this->assertSame('10', $response->header('Content-Length'));

        $disposition = (string) $response->header('Content-Disposition');
        $this->assertStringStartsWith('attachment; filename="', $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
        $this->assertSame(1, preg_match('/filename="([^"]*)"/', $disposition, $m), 'navodnik iz imena ne smije probiti zaglavlje');
        $this->assertStringContainsString("filename*=UTF-8''", $disposition);
        $this->assertStringContainsString(rawurlencode('čćž'), $disposition);
    }

    public function testResponseFileInlineAndMissingFile(): void
    {
        $path = Storage::disk()->path('a.txt');
        Storage::put('a.txt', 'x');

        $this->assertStringStartsWith('inline;', Response::file($path, 'a.txt', null, true)->getHeaders()['Content-Disposition']);

        $this->expectException(\River\Core\Exceptions\HttpException::class);
        Response::file(Storage::disk()->path('missing.txt'));
    }

    public function testStorageFacadeUsesTheDefaultDisk(): void
    {
        Storage::put('x/y.txt', 'hello');

        $this->assertSame('hello', Storage::get('x/y.txt'));
        $this->assertTrue(Storage::disk('local')->exists('x/y.txt'));
        $this->assertTrue(Storage::exists('x/y.txt'));

        Storage::delete('x/y.txt');
        $this->assertFalse(Storage::exists('x/y.txt'));
    }

    public function testUnknownDiskIsAnError(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Storage::disk('nope');
    }

    public function testFakeDisksDoNotTouchTheRealStorageFolder(): void
    {
        $root = Storage::disk('local')->root();

        $this->assertStringStartsWith(sys_get_temp_dir(), $root);
        $this->assertStringNotContainsString('storage/app', $root);
    }
}
