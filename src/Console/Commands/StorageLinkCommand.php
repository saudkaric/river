<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Console\Command;

class StorageLinkCommand extends Command
{
    protected string $name = 'storage:link';
    protected string $description = 'Link public/storage to storage/app/public (so public disk files are reachable from the web)';

    public function handle(array $args, array $options): int
    {
        $link = $this->app->basePath('public/storage');
        $target = $this->app->basePath('storage/app/public');

        if (!is_dir($target)) {
            mkdir($target, 0777, true);
        }

        if (is_link($link)) {
            $this->comment('The link public/storage already exists.');

            return 0;
        }

        if (file_exists($link)) {
            $this->error('public/storage already exists and is not a link.');

            return 1;
        }

        if (!symlink('../storage/app/public', $link)) {
            $this->error('Could not create the link.');

            return 1;
        }

        $this->info('Linked public/storage => storage/app/public');

        return 0;
    }
}
