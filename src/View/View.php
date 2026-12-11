<?php

declare(strict_types=1);

namespace River\Core\View;

use RuntimeException;
use Throwable;

class View
{
    private array $sections = [];
    private array $sectionStack = [];
    private array $data = [];
    private ?string $parent = null;

    public function __construct(
        private string $viewsPath,
        private string $cachePath,
    ) {}

    public function render(string $view, array $data = []): string
    {
        $this->sections = [];
        $this->sectionStack = [];
        $this->parent = null;

        return $this->renderTemplate($view, $data);
    }

    private function renderTemplate(string $view, array $data): string
    {
        $this->parent = null;
        $this->data = $data;

        $output = $this->evaluate($this->compiled($view), $data);

        if ($this->parent !== null) {
            return $this->renderTemplate($this->parent, $data);
        }

        return $output;
    }

    // --- metode koje poziva kompajlirani template ---

    public function extend(string $view): void
    {
        $this->parent = $view;
    }

    public function exists(string $view): bool
    {
        return is_file($this->viewsPath . '/' . str_replace('.', '/', $view) . '.blade.php');
    }

    public function startSection(string $name, ?string $content = null): void
    {
        if ($content !== null) {
            $this->sections[$name] = e($content);
            return;
        }

        $this->sectionStack[] = $name;
        ob_start();
    }

    public function endSection(): void
    {
        $name = array_pop($this->sectionStack);
        $this->sections[$name] = ob_get_clean();
    }

    public function yieldSection(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    public function includeView(string $view, array $data = []): string
    {
        $parent = $this->parent;
        $output = $this->evaluate($this->compiled($view), $data + $this->data);
        $this->parent = $parent;

        return $output;
    }

    // --- interno ---

    private function evaluate(string $__file, array $__data): string
    {
        extract($__data);
        ob_start();

        try {
            include $__file;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return ob_get_clean();
    }

    private function compiled(string $view): string
    {
        $source = $this->viewsPath . '/' . str_replace('.', '/', $view) . '.blade.php';

        if (!is_file($source)) {
            throw new RuntimeException("View [$view] not found.");
        }

        $cached = $this->cachePath . '/' . md5($source) . '.php';

        if (!is_file($cached) || filemtime($cached) < filemtime($source)) {
            if (!is_dir($this->cachePath)) {
                mkdir($this->cachePath, 0777, true);
            }
            file_put_contents($cached, $this->compile(file_get_contents($source)));
        }

        return $cached;
    }

    private function compile(string $s): string
    {
        $paren = '(\((?:[^()]++|(?1))*\))';

        $s = preg_replace('/\{\{--.*?--\}\}/s', '', $s);
        $s = preg_replace('/\{!!\s*(.+?)\s*!!\}/s', '<?= $1 ?>', $s);
        $s = preg_replace('/\{\{\s*(.+?)\s*\}\}/s', '<?= e($1) ?>', $s);

        // @if (...), @elseif (...), @foreach (...), @for (...), @while (...)
        $s = preg_replace('/(?<!\w)@(if|elseif|foreach|for|while)\s*(\((?:[^()]++|(?2))*\))/', '<?php $1$2: ?>', $s);
        $s = preg_replace('/(?<!\w)@else\b/', '<?php else: ?>', $s);
        $s = preg_replace('/(?<!\w)@end(if|foreach|for|while)\b/', '<?php end$1; ?>', $s);

        // @forelse ($items as $item) ... @empty ... @endforelse  (ugniježđeno radi: svaki nivo ima svoju zastavicu)
        $depth = 0;
        $hasEmpty = [];
        $s = preg_replace_callback(
            '/(?<!\w)@(?:forelse\s*(\((?:[^()]++|(?1))*\))|(empty)(?![\w(])(?!\s*\()|(endforelse)\b)/',
            function (array $m) use (&$depth, &$hasEmpty) {
                if (($m[1] ?? '') !== '') {
                    $depth++;
                    $hasEmpty[$depth] = false;

                    return '<?php $__empty_' . $depth . ' = true; foreach ' . $m[1] . ': $__empty_' . $depth . ' = false; ?>';
                }

                if (($m[2] ?? '') !== '') {
                    $hasEmpty[$depth] = true;

                    return '<?php endforeach; if ($__empty_' . $depth . '): ?>';
                }

                $closing = $hasEmpty[$depth] ? '<?php endif; ?>' : '<?php endforeach; ?>';
                $depth--;

                return $closing;
            },
            $s
        );

        // @isset ($x), @empty ($x), @unless ($cond)
        $s = preg_replace('/(?<!\w)@(isset|empty)\s*(\((?:[^()]++|(?2))*\))/', '<?php if ($1$2): ?>', $s);
        $s = preg_replace('/(?<!\w)@unless\s*(\((?:[^()]++|(?1))*\))/', '<?php if (!$1): ?>', $s);
        $s = preg_replace('/(?<!\w)@can\s*(\((?:[^()]++|(?1))*\))/', '<?php if (can$1): ?>', $s);
        $s = preg_replace('/(?<!\w)@cannot\s*(\((?:[^()]++|(?1))*\))/', '<?php if (!can$1): ?>', $s);
        $s = preg_replace('/(?<!\w)@end(isset|empty|unless|can|cannot)\b/', '<?php endif; ?>', $s);

        // layout direktive
        $s = preg_replace('/(?<!\w)@extends\s*' . $paren . '/', '<?php $this->extend$1; ?>', $s);
        $s = preg_replace('/(?<!\w)@section\s*' . $paren . '/', '<?php $this->startSection$1; ?>', $s);
        $s = preg_replace('/(?<!\w)@endsection\b/', '<?php $this->endSection(); ?>', $s);
        $s = preg_replace('/(?<!\w)@yield\s*' . $paren . '/', '<?= $this->yieldSection$1 ?>', $s);
        $s = preg_replace('/(?<!\w)@include\s*' . $paren . '/', '<?= $this->includeView$1 ?>', $s);
        $s = preg_replace('/(?<!\w)@csrf\b/', '<?= csrf_field() ?>', $s);
        $s = preg_replace('/(?<!\w)@method\s*' . $paren . '/', '<?= method_field$1 ?>', $s);

        return $s;
    }
}
