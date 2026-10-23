<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

class MakeMiddlewareCommand extends GeneratorCommand
{
    protected string $name = 'make:middleware';
    protected string $description = 'Create a new middleware';

    protected function directory(): string     { return 'app/Middleware'; }
    protected function rootNamespace(): string { return 'App\Middleware'; }

    protected function stub(string $namespace, string $class): string
    {
        return str_replace(['{{namespace}}', '{{class}}'], [$namespace, $class], <<<'STUB'
        <?php

        declare(strict_types=1);

        namespace {{namespace}};

        use Closure;
        use River\Core\Http\Request;
        use River\Core\Http\Response;
        use River\Core\Middleware\Middleware;

        class {{class}} implements Middleware
        {
            public function handle(Request $request, Closure $next): Response
            {
                return $next($request);
            }
        }

        STUB);
    }
}
