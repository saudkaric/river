<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Console\Command;
use River\Core\Routing\Route;

class RouteListCommand extends Command
{
    protected string $name = 'route:list';
    protected string $description = 'List all registered routes';

    public function handle(array $args, array $options): int
    {
        Route::setRouter($this->app->router());
        require $this->app->basePath('routes/web.php');

        $rows = $this->app->router()->all();
        usort($rows, fn($a, $b) => [$a[1]->path, $a[0]] <=> [$b[1]->path, $b[0]]);

        $short = fn(string $class) => basename(str_replace('\\', '/', $class));

        printf("\033[33m%-7s %-32s %-26s %-34s %s\033[0m\n", 'METHOD', 'URI', 'NAME', 'HANDLER', 'MIDDLEWARE');

        foreach ($rows as [$method, $route]) {
            $handler = is_array($route->handler)
                ? $short($route->handler[0]) . '@' . $route->handler[1]
                : 'Closure';

            printf(
                "%-7s %-32s %-26s %-34s %s\n",
                $method,
                $route->path,
                $route->name ?? '',
                $handler,
                implode(', ', array_map(fn($m) => is_string($m) ? $short($m) : 'instance', $route->middleware))
            );
        }

        return 0;
    }
}
