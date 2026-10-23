<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Database\Model;

class MakeModelCommand extends GeneratorCommand
{
    protected string $name = 'make:model';
    protected string $description = 'Create a new model (add --migration to create the table migration too)';

    protected function directory(): string     { return 'app/Models'; }
    protected function rootNamespace(): string { return 'App\Models'; }

    public function handle(array $args, array $options): int
    {
        $code = parent::handle($args, $options);

        if ($code === 0 && isset($options['migration'])) {
            $table = Model::tableFor($args[0]);

            return $this->app->make(MakeMigrationCommand::class)->handle(["create_{$table}_table"], []);
        }

        return $code;
    }

    protected function stub(string $namespace, string $class): string
    {
        return str_replace(['{{namespace}}', '{{class}}'], [$namespace, $class], <<<'STUB'
        <?php

        declare(strict_types=1);

        namespace {{namespace}};

        use River\Core\Database\Model;

        class {{class}} extends Model
        {
            protected array $fillable = [];
        }

        STUB);
    }
}
