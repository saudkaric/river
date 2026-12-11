<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Http\UploadedFile;
use River\Core\Testing\Upload;

class UploadedFileTest extends TestCase
{
    public function testMimeTypeAndExtensionComeFromTheContentNotTheName(): void
    {
        $png = Upload::image('holiday.jpg');
        $this->assertSame('image/png', $png->mimeType());
        $this->assertSame('png', $png->extension());
        $this->assertTrue($png->isImage());

        $disguised = Upload::text('evil.php', '<?php echo 1; ?>');
        $this->assertNotSame('php', $disguised->extension(), 'ekstenzija nikad ne dolazi od klijenta');

        $pdf = Upload::pdf('report.txt');
        $this->assertSame('application/pdf', $pdf->mimeType());
        $this->assertSame('pdf', $pdf->extension());
        $this->assertFalse($pdf->isImage());
    }

    public function testTheClientMimeTypeIsKeptButNeverTrusted(): void
    {
        $file = Upload::make('a.png', '<script>alert(1)</script>', 'image/png');

        $this->assertSame('image/png', $file->clientMimeType());
        $this->assertFalse($file->isImage());
    }

    public function testSvgIsNotAnImage(): void
    {
        $svg = Upload::make('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml');

        $this->assertFalse($svg->isImage());
    }

    public function testHashNameIsRandomAndUsesTheRealExtension(): void
    {
        $file = Upload::image('../../etc/passwd.php');

        $a = $file->hashName();
        $b = $file->hashName();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}\.png$/', $a);
        $this->assertNotSame($a, $b);
    }

    public function testHashNameForUnknownContentHasNoExtension(): void
    {
        $file = Upload::make('data.php', random_bytes(64) . "\0\1\2");

        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}$/', $file->hashName());
    }

    public function testClientNameIsStrippedOfPathsAndControlCharacters(): void
    {
        $cases = [
            '../../etc/passwd'     => 'passwd',
            'C:\\Users\\me\\a.png' => 'a.png',
            "line\nbreak\t.txt"    => 'linebreak.txt',
            '   '                  => 'file',
            'čćžšđ.pdf'            => 'čćžšđ.pdf',
        ];

        foreach ($cases as $given => $expected) {
            $this->assertSame($expected, Upload::make((string) $given, 'a')->clientName(), var_export($given, true));
        }

        $this->assertSame(255, mb_strlen(Upload::make(str_repeat('a', 400) . '.txt', 'a')->clientName()));
    }

    public function testSizeIsReadFromTheFileWhenNotGiven(): void
    {
        $this->assertSame(5, Upload::text('a.txt', 'hello')->size());
        $this->assertSame(2048, Upload::text('a.txt', 'x', 2)->size());
    }

    public function testValidity(): void
    {
        $this->assertTrue(Upload::image()->isValid());

        $this->assertFalse((new UploadedFile('/definitely/missing', 'a.png', null, UPLOAD_ERR_OK, 10, true))->isValid(), 'fajl ne postoji');
        $this->assertFalse((new UploadedFile(Upload::image()->path(), 'a.png', null, UPLOAD_ERR_INI_SIZE, 10, true))->isValid(), 'PHP prijavio grešku');
        $this->assertFalse((new UploadedFile(Upload::image()->path(), 'a.png'))->isValid(), 'nije stvarni HTTP upload (is_uploaded_file)');
    }

    public function testErrorMessages(): void
    {
        $this->assertStringContainsString('larger', (new UploadedFile('/x', 'a', null, UPLOAD_ERR_INI_SIZE))->errorMessage());
        $this->assertStringContainsString('partially', (new UploadedFile('/x', 'a', null, UPLOAD_ERR_PARTIAL))->errorMessage());
        $this->assertSame(UPLOAD_ERR_PARTIAL, (new UploadedFile('/x', 'a', null, UPLOAD_ERR_PARTIAL))->error());
    }

    public function testContents(): void
    {
        $this->assertSame('hello', Upload::text('a.txt', 'hello')->contents());
    }

    public function testFromGlobalsSingleFile(): void
    {
        $files = UploadedFile::fromGlobals([
            'avatar' => ['name' => 'me.png', 'type' => 'image/png', 'tmp_name' => '/tmp/phpA', 'error' => 0, 'size' => 120],
        ]);

        $this->assertInstanceOf(UploadedFile::class, $files['avatar']);
        $this->assertSame('me.png', $files['avatar']->clientName());
        $this->assertSame(120, $files['avatar']->size());
        $this->assertSame('image/png', $files['avatar']->clientMimeType());
    }

    public function testFromGlobalsSkipsFieldsWithNoFileChosen(): void
    {
        $files = UploadedFile::fromGlobals([
            'avatar' => ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0],
        ]);

        $this->assertSame([], $files);
    }

    public function testFromGlobalsKeepsFailedUploadsSoValidationCanReportThem(): void
    {
        $files = UploadedFile::fromGlobals([
            'doc' => ['name' => 'big.pdf', 'type' => 'application/pdf', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0],
        ]);

        $this->assertFalse($files['doc']->isValid());
        $this->assertSame(UPLOAD_ERR_INI_SIZE, $files['doc']->error());
    }

    public function testFromGlobalsNormalizesArraysOfFiles(): void
    {
        $files = UploadedFile::fromGlobals([
            'docs' => [
                'name'     => ['a.txt', '', 'c.txt'],
                'type'     => ['text/plain', '', 'text/plain'],
                'tmp_name' => ['/tmp/a', '', '/tmp/c'],
                'error'    => [0, UPLOAD_ERR_NO_FILE, 0],
                'size'     => [1, 0, 3],
            ],
        ]);

        $this->assertSame([0, 2], array_keys($files['docs']), 'prazan slot je preskočen');
        $this->assertSame('a.txt', $files['docs'][0]->clientName());
        $this->assertSame('c.txt', $files['docs'][2]->clientName());
    }
}
