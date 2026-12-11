<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use River\Core\Filesystem\LocalDisk;
use River\Core\Http\UploadedFile;
use River\Core\Testing\Upload;
use RuntimeException;

class LocalDiskTest extends TestCase
{
    private string $root;
    private LocalDisk $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir() . '/river-disk-' . uniqid();
        mkdir($this->root);

        $this->disk = new LocalDisk($this->root, '/storage');
    }

    protected function tearDown(): void
    {
        (new LocalDisk($this->root))->purge();

        parent::tearDown();
    }

    public function testPutGetExistsDelete(): void
    {
        $this->assertFalse($this->disk->exists('a/b.txt'));

        $this->assertTrue($this->disk->put('a/b.txt', 'hello'));

        $this->assertTrue($this->disk->exists('a/b.txt'));
        $this->assertSame('hello', $this->disk->get('a/b.txt'));
        $this->assertSame(5, $this->disk->size('a/b.txt'));
        $this->assertSame('text/plain', $this->disk->mimeType('a/b.txt'));

        $this->assertTrue($this->disk->delete('a/b.txt'));
        $this->assertFalse($this->disk->exists('a/b.txt'));
        $this->assertTrue($this->disk->delete('a/b.txt'), 'brisanje nepostojećeg nije greška');
    }

    public function testDeleteSeveral(): void
    {
        $this->disk->put('1.txt', 'a');
        $this->disk->put('2.txt', 'b');

        $this->disk->delete(['1.txt', '2.txt']);

        $this->assertSame([], $this->disk->files());
    }

    public function testGetMissingFileThrows(): void
    {
        $this->expectException(RuntimeException::class);

        $this->disk->get('nope.txt');
    }

    public function testPathTraversalIsRejectedEverywhere(): void
    {
        foreach (['../x', 'a/../../x', '..', 'a/..', "a/\0b"] as $bad) {
            foreach ([
                fn() => $this->disk->put($bad, 'x'),
                fn() => $this->disk->get($bad),
                fn() => $this->disk->exists($bad),
                fn() => $this->disk->delete($bad),
                fn() => $this->disk->url($bad),
            ] as $call) {
                try {
                    $call();
                    $this->fail("Expected [$bad] to be rejected.");
                } catch (InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function testPathsAreNormalizedInsideTheRoot(): void
    {
        $this->assertSame($this->root . '/a/b.txt', $this->disk->path('/a//./b.txt'));
        $this->assertSame($this->root . '/a/b.txt', $this->disk->path('a\\b.txt'));
        $this->assertSame($this->root, $this->disk->path(''));
        $this->assertSame($this->root, $this->disk->path('/'));
    }

    public function testPutFileUsesARandomNameAndReturnsTheRelativePath(): void
    {
        $path = $this->disk->putFile('notes/1', Upload::image('../../evil.php'));

        $this->assertMatchesRegularExpression('#^notes/1/[a-f0-9]{40}\.png$#', $path);
        $this->assertTrue($this->disk->exists($path));
        $this->assertSame(1, count($this->disk->files('notes/1')));
        $this->assertSame([], glob($this->root . '/*.php') ?: []);
    }

    public function testPutFileWithAnExplicitName(): void
    {
        $this->assertSame('docs/report.pdf', $this->disk->putFile('docs', Upload::pdf(), 'report.pdf'));
        $this->assertSame('x.txt', $this->disk->putFile('', Upload::text(), 'x.txt'), 'bez foldera');
    }

    public function testPutFileRejectsNamesThatCarryAPath(): void
    {
        foreach (['../x.png', 'a/b.png', 'a\\b.png', ''] as $name) {
            try {
                $this->disk->putFile('docs', Upload::image(), $name);
                $this->fail("Expected [$name] to be rejected.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPutFileRefusesInvalidUploads(): void
    {
        $failed = new UploadedFile(Upload::image()->path(), 'a.png', null, UPLOAD_ERR_PARTIAL, null, true);

        $this->assertFalse($this->disk->putFile('docs', $failed));
        $this->assertSame([], $this->disk->files('docs'));
    }

    public function testFilesListsOnlyFilesOfOneFolderSorted(): void
    {
        $this->disk->put('d/b.txt', '1');
        $this->disk->put('d/a.txt', '2');
        $this->disk->put('d/sub/c.txt', '3');
        $this->disk->put('root.txt', '4');

        $this->assertSame(['d/a.txt', 'd/b.txt'], $this->disk->files('d'));
        $this->assertSame(['root.txt'], $this->disk->files());
        $this->assertSame([], $this->disk->files('missing'));
    }

    public function testCopyAndMove(): void
    {
        $this->disk->put('a.txt', 'data');

        $this->assertTrue($this->disk->copy('a.txt', 'x/copy.txt'));
        $this->assertTrue($this->disk->move('a.txt', 'y/moved.txt'));

        $this->assertFalse($this->disk->exists('a.txt'));
        $this->assertSame('data', $this->disk->get('x/copy.txt'));
        $this->assertSame('data', $this->disk->get('y/moved.txt'));
        $this->assertFalse($this->disk->copy('nope.txt', 'z.txt'));
    }

    public function testDirectories(): void
    {
        $this->disk->makeDirectory('a/b');
        $this->assertDirectoryExists($this->root . '/a/b');

        $this->disk->put('a/b/c.txt', 'x');
        $this->assertTrue($this->disk->deleteDirectory('a'));
        $this->assertDirectoryDoesNotExist($this->root . '/a');
        $this->assertTrue($this->disk->deleteDirectory('missing'));
    }

    public function testTheRootCannotBeDeleted(): void
    {
        $this->expectException(LogicException::class);

        $this->disk->deleteDirectory('/');
    }

    public function testUrl(): void
    {
        $this->assertSame('/storage/notes/a.png', $this->disk->url('notes/a.png'));
        $this->assertSame('/storage/notes/a.png', $this->disk->url('/notes/a.png'));
    }

    public function testDiskWithoutUrlCannotBuildOne(): void
    {
        $this->expectException(LogicException::class);

        (new LocalDisk($this->root))->url('a.png');
    }
}
