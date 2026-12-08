<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Application;
use River\Core\Console\Command;
use River\Core\Queue\FailedJobRepository;
use River\Core\Queue\JobPayload;

class QueueFailedCommand extends Command
{
    protected string $name = 'queue:failed';
    protected string $description = 'List failed jobs';

    public function __construct(Application $app, private FailedJobRepository $failed)
    {
        parent::__construct($app);
    }

    public function handle(array $args, array $options): int
    {
        $rows = $this->failed->all();

        if ($rows === []) {
            $this->line('No failed jobs.');

            return 0;
        }

        foreach ($rows as $row) {
            $message = strtok((string) $row['exception'], "\n");

            $this->line(sprintf(
                '#%d  %s  %s/%s  %s',
                $row['id'], $row['failed_at'], $row['connection'], $row['queue'], JobPayload::name((string) $row['payload'])
            ));
            $this->comment('      ' . $message);
        }

        return 0;
    }
}
