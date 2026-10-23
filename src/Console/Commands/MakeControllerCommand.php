<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

class MakeControllerCommand extends GeneratorCommand
{
    protected string $name = 'make:controller';
    protected string $description = 'Create a new controller (e.g. make:controller Admin/UserController)';

    protected function directory(): string     { return 'app/Controllers'; }
    protected function rootNamespace(): string { return 'App\Controllers'; }

    protected function stub(string $namespace, string $class): string
    {
        return str_replace(['{{namespace}}', '{{class}}'], [$namespace, $class], <<<'STUB'
        <?php

        declare(strict_types=1);

        namespace {{namespace}};

        use River\Core\Http\Request;

        class {{class}}
        {
            public function index(Request $request): string
            {
                return '{{class}}';
            }
        }

        STUB);
    }
}
