<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

class MakeSeederCommand extends GeneratorCommand
{
    protected string $name = 'make:seeder';
    protected string $description = 'Create a new seeder (e.g. make:seeder PostSeeder)';

    protected function directory(): string     { return 'database/seeders'; }
    protected function rootNamespace(): string { return 'Database\Seeders'; }

    protected function stub(string $namespace, string $class): string
    {
        return str_replace(['{{namespace}}', '{{class}}'], [$namespace, $class], <<<'STUB'
        <?php

        declare(strict_types=1);

        namespace {{namespace}};

        use River\Core\Database\Seeder;

        class {{class}} extends Seeder
        {
            public function run(): void
            {
                //
            }
        }

        STUB);
    }
}
