<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Console\Command;

class MakeMigrationCommand extends Command
{
    protected string $name = 'make:migration';
    protected string $description = 'Create a new migration (e.g. make:migration create_posts_table)';

    public function handle(array $args, array $options): int
    {
        $name = $args[0] ?? null;

        if ($name === null || !preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            $this->error('Provide a snake_case name, e.g. create_posts_table.');

            return 1;
        }

        $dir = $this->app->basePath('database/migrations');

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        if (glob("$dir/*_$name.php")) {
            $this->error("A migration named [$name] already exists.");

            return 1;
        }

        $stub = preg_match('/^create_(\w+)_table$/', $name, $m)
            ? str_replace('{{table}}', $m[1], $this->createStub())
            : $this->blankStub();

        $file = date('Y_m_d_His') . "_$name.php";
        file_put_contents("$dir/$file", $stub);

        $this->info("Created: database/migrations/$file");

        return 0;
    }

    private function createStub(): string
    {
        return <<<'STUB'
        <?php

        declare(strict_types=1);

        use River\Core\Database\Migrations\Migration;
        use River\Core\Database\Schema\Blueprint;
        use River\Core\Database\Schema\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('{{table}}', function (Blueprint $table) {
                    $table->id();
                    $table->timestamps();
                });
            }

            public function down(): void
            {
                Schema::dropIfExists('{{table}}');
            }
        };

        STUB;
    }

    private function blankStub(): string
    {
        return <<<'STUB'
        <?php

        declare(strict_types=1);

        use River\Core\Database\Migrations\Migration;
        use River\Core\Database\Schema\Blueprint;
        use River\Core\Database\Schema\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                //
            }

            public function down(): void
            {
                //
            }
        };

        STUB;
    }
}
