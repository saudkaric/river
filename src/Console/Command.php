<?php

declare(strict_types=1);

namespace River\Core\Console;

use River\Core\Application;

abstract class Command
{
    protected string $name = '';
    protected string $description = '';

    public function __construct(protected Application $app) {}

    public function name(): string        { return $this->name; }
    public function description(): string { return $this->description; }

    /** @param string[] $args  @param array<string, string|true> $options */
    abstract public function handle(array $args, array $options): int;

    protected function line(string $text = ''): void { echo $text . PHP_EOL; }
    protected function info(string $text): void     { echo "\033[32m$text\033[0m" . PHP_EOL; }
    protected function comment(string $text): void  { echo "\033[33m$text\033[0m" . PHP_EOL; }
    protected function error(string $text): void    { fwrite(STDERR, "\033[31m$text\033[0m" . PHP_EOL); }
}
