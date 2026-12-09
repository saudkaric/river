<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Console\Command;

class HelloCommand extends Command
{
    protected string $name = 'app:hello';
    protected string $description = 'Test command registered from config';

    public function handle(array $args, array $options): int
    {
        $this->line('hello from app');

        return 0;
    }
}
