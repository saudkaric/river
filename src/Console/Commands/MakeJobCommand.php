<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

class MakeJobCommand extends GeneratorCommand
{
    protected string $name = 'make:job';
    protected string $description = 'Create a new queued job (e.g. make:job SendInvoice)';

    protected function directory(): string     { return 'app/Jobs'; }
    protected function rootNamespace(): string { return 'App\Jobs'; }

    protected function stub(string $namespace, string $class): string
    {
        return str_replace(['{{namespace}}', '{{class}}'], [$namespace, $class], <<<'STUB'
        <?php

        declare(strict_types=1);

        namespace {{namespace}};

        use River\Core\Queue\Job;

        class {{class}} extends Job
        {
            public int $tries = 3;
            public int|array $backoff = [10, 60];

            public function __construct()
            {
                //
            }

            public function handle(): void
            {
                //
            }
        }

        STUB);
    }
}
