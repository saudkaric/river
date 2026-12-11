<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

class MakeFactoryCommand extends GeneratorCommand
{
    protected string $name = 'make:factory';
    protected string $description = 'Create a new model factory (e.g. make:factory NoteFactory)';

    protected function directory(): string     { return 'database/factories'; }
    protected function rootNamespace(): string { return 'Database\Factories'; }

    protected function stub(string $namespace, string $class): string
    {
        return str_replace(['{{namespace}}', '{{class}}'], [$namespace, $class], <<<'STUB'
        <?php

        declare(strict_types=1);

        namespace {{namespace}};

        use River\Core\Database\Factory;

        class {{class}} extends Factory
        {
            public function definition(): array
            {
                return [
                    // 'title' => $this->fake()->sentence(),
                ];
            }
        }

        STUB);
    }
}
