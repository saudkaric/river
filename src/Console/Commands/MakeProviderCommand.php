<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

class MakeProviderCommand extends GeneratorCommand
{
    protected string $name = 'make:provider';
    protected string $description = 'Create a new service provider (then add it to config/app.php)';

    protected function directory(): string     { return 'app/Providers'; }
    protected function rootNamespace(): string { return 'App\Providers'; }

    protected function stub(string $namespace, string $class): string
    {
        return str_replace(['{{namespace}}', '{{class}}'], [$namespace, $class], <<<'STUB'
        <?php

        declare(strict_types=1);

        namespace {{namespace}};

        use River\Core\Providers\ServiceProvider;

        class {{class}} extends ServiceProvider
        {
            public function register(): void
            {
                //
            }

            public function boot(): void
            {
                //
            }
        }

        STUB);
    }
}
