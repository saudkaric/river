<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\View\View;
use RuntimeException;

class ViewTest extends TestCase
{
    private string $dir;
    private View $view;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/river-view-' . uniqid();
        mkdir($this->dir . '/views', 0777, true);

        $this->view = new View($this->dir . '/views', $this->dir . '/cache');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->dir);

        parent::tearDown();
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            is_dir("$dir/$item") ? $this->removeDirectory("$dir/$item") : unlink("$dir/$item");
        }

        rmdir($dir);
    }

    private function write(string $name, string $contents): void
    {
        $path = $this->dir . '/views/' . str_replace('.', '/', $name) . '.blade.php';

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $contents);
    }

    public function testEchoIsEscapedAndRawIsNot(): void
    {
        $this->write('page', '{{ $x }}|{!! $x !!}');

        $this->assertSame('&lt;b&gt;|<b>', $this->view->render('page', ['x' => '<b>']));
    }

    public function testEscapesQuotes(): void
    {
        $this->write('page', '{{ $x }}');

        $this->assertSame('&quot;a&quot; &amp; &#039;b&#039;', $this->view->render('page', ['x' => '"a" & \'b\'']));
    }

    public function testCommentsAreRemoved(): void
    {
        $this->write('page', 'a{{-- hidden --}}b');

        $this->assertSame('ab', $this->view->render('page'));
    }

    public function testIfElseifElse(): void
    {
        $this->write('page', "@if (\$n > 5)\nbig\n@elseif (\$n > 2)\nmid\n@else\nsmall\n@endif");

        $this->assertSame('big', trim($this->view->render('page', ['n' => 9])));
        $this->assertSame('mid', trim($this->view->render('page', ['n' => 3])));
        $this->assertSame('small', trim($this->view->render('page', ['n' => 1])));
    }

    public function testForeach(): void
    {
        $this->write('page', '@foreach ($items as $item)[{{ $item }}]@endforeach');

        $this->assertSame('[a][b][c]', $this->view->render('page', ['items' => ['a', 'b', 'c']]));
    }

    public function testConditionWithNestedParentheses(): void
    {
        $this->write('page', "@if (count(array_filter(\$items, fn(\$i) => \$i > 1)) === 2)\nyes\n@endif");

        $this->assertSame('yes', trim($this->view->render('page', ['items' => [1, 2, 3]])));
    }

    public function testLayoutWithSections(): void
    {
        $this->write('layout', '<title>@yield(\'title\')</title><main>@yield(\'content\')</main>');
        $this->write('child', "@extends('layout')\n@section('title', 'Hello & bye')\n@section('content')<p>{{ \$name }}</p>@endsection");

        $html = $this->view->render('child', ['name' => 'Saud']);

        $this->assertSame('<title>Hello &amp; bye</title><main><p>Saud</p></main>', $html);
    }

    public function testYieldDefault(): void
    {
        $this->write('page', "@yield('missing', 'default')");

        $this->assertSame('default', $this->view->render('page'));
    }

    public function testInclude(): void
    {
        $this->write('partials.badge', '<i>{{ $label }}</i>');
        $this->write('page', "A @include('partials.badge', ['label' => 'x']) B");

        $this->assertSame('A <i>x</i> B', $this->view->render('page'));
    }

    public function testIncludeSeesParentData(): void
    {
        $this->write('partials.who', '{{ $name }}');
        $this->write('page', "@include('partials.who')");

        $this->assertSame('Saud', $this->view->render('page', ['name' => 'Saud']));
    }

    public function testExists(): void
    {
        $this->write('auth.login', 'x');

        $this->assertTrue($this->view->exists('auth.login'));
        $this->assertFalse($this->view->exists('auth.missing'));
    }

    public function testMissingViewThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('View [nope] not found.');

        $this->view->render('nope');
    }

    public function testExceptionInTemplateDoesNotLeakOutputBuffers(): void
    {
        $this->write('boom', 'before{{ $x->missing() }}');

        $level = ob_get_level();

        try {
            $this->view->render('boom', ['x' => new \stdClass()]);
            $this->fail('Expected an Error.');
        } catch (\Error) {
            $this->assertSame($level, ob_get_level());
        }
    }
}
