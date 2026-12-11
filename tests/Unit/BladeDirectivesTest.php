<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\View\View;

class BladeDirectivesTest extends TestCase
{
    private string $dir;
    private View $view;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/river-blade-' . uniqid();
        mkdir($this->dir . '/views', 0777, true);

        $this->view = new View($this->dir . '/views', $this->dir . '/cache');
    }

    protected function tearDown(): void
    {
        foreach (array_merge(glob($this->dir . '/views/*') ?: [], glob($this->dir . '/cache/*') ?: []) as $file) {
            unlink($file);
        }

        @rmdir($this->dir . '/views');
        @rmdir($this->dir . '/cache');
        @rmdir($this->dir);

        parent::tearDown();
    }

    private function render(string $template, array $data = []): string
    {
        file_put_contents($this->dir . '/views/t.blade.php', $template);

        return preg_replace('/\s+/', ' ', trim($this->view->render('t', $data)));
    }

    public function testForelseListsItems(): void
    {
        $out = $this->render("@forelse (\$items as \$item)<li>{{ \$item }}</li>@empty<p>none</p>@endforelse", ['items' => ['a', 'b']]);

        $this->assertSame('<li>a</li><li>b</li>', $out);
    }

    public function testForelseShowsEmptyBlock(): void
    {
        $out = $this->render("@forelse (\$items as \$item)<li>{{ \$item }}</li>@empty<p>none</p>@endforelse", ['items' => []]);

        $this->assertSame('<p>none</p>', $out);
    }

    public function testForelseWorksWithKeysAndMethodCallsInTheExpression(): void
    {
        $out = $this->render("@forelse (array_filter(\$items) as \$k => \$v){{ \$k }}={{ \$v }};@empty-@endforelse", ['items' => ['x' => 1, 'y' => 0, 'z' => 3]]);

        $this->assertSame('x=1;z=3;', $out);
    }

    public function testNestedForelseKeepsSeparateEmptyFlags(): void
    {
        $tpl = "@forelse (\$groups as \$g)[{{ \$g['name'] }}:@forelse (\$g['items'] as \$i){{ \$i }},@empty none @endforelse]@empty NO GROUPS @endforelse";

        $out = $this->render($tpl, ['groups' => [['name' => 'A', 'items' => [1, 2]], ['name' => 'B', 'items' => []]]]);

        $this->assertSame('[A:1,2,][B: none ]', $out);
        $this->assertSame('NO GROUPS', $this->render($tpl, ['groups' => []]));
    }

    public function testTwoSiblingForelseBlocksDoNotShareState(): void
    {
        $tpl = "@forelse (\$a as \$x){{ \$x }}@empty A-empty @endforelse|@forelse (\$b as \$x){{ \$x }}@empty B-empty @endforelse";

        $this->assertSame('1| B-empty', $this->render($tpl, ['a' => [1], 'b' => []]));
        $this->assertSame('A-empty |2', $this->render($tpl, ['a' => [], 'b' => [2]]));
    }

    public function testForelseOutputIsEscapedLikeForeach(): void
    {
        $out = $this->render("@forelse (\$items as \$item){{ \$item }}@empty -@endforelse", ['items' => ['<b>']]);

        $this->assertSame('&lt;b&gt;', $out);
    }

    public function testIssetAndEmpty(): void
    {
        $tpl = "@isset(\$name)hi {{ \$name }} @endisset @empty(\$list)no list @endempty";

        $this->assertSame('hi Saud no list', $this->render($tpl, ['name' => 'Saud', 'list' => []]));
        $this->assertSame('', $this->render($tpl, ['list' => [1]]));
    }

    public function testEmptyWithParenthesesIsNotConfusedWithForelseEmpty(): void
    {
        $tpl = "@forelse (\$items as \$i){{ \$i }}@empty<i>none</i>@endforelse @empty(\$other)other-empty @endempty";

        $this->assertSame('<i>none</i> other-empty', $this->render($tpl, ['items' => [], 'other' => '']));
    }

    public function testUnless(): void
    {
        $tpl = "@unless(\$admin)user @endunless";

        $this->assertSame('user', $this->render($tpl, ['admin' => false]));
        $this->assertSame('', $this->render($tpl, ['admin' => true]));
    }

    public function testExistingDirectivesStillWork(): void
    {
        $tpl = "@if(\$a)A @elseif(\$b)B @else C @endif @foreach(\$l as \$i){{ \$i }}@endforeach @for(\$n=0;\$n<2;\$n++){{ \$n }}@endfor";

        $this->assertSame('B 12 01', $this->render($tpl, ['a' => false, 'b' => true, 'l' => [1, 2]]));
    }
}
