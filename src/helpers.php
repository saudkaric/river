<?php

declare(strict_types=1);

use River\Core\Application;
use River\Core\Config\Config;
use River\Core\Http\Response;
use River\Core\Support\Env;
use River\Core\View\View;
use River\Core\Exceptions\HttpException;
use River\Core\Session\Session;
use River\Core\Auth\AuthManager;
use River\Core\Routing\Router;
use River\Core\Log\Logger;
use River\Core\Cache\Store;
use River\Core\Events\Dispatcher;
use River\Core\Queue\Job;
use River\Core\Queue\QueueManager;

if (!function_exists('app')) {
    function app(?string $abstract = null, array $params = []): mixed
    {
        $app = Application::getInstance();

        return $abstract === null ? $app : $app->make($abstract, $params);
    }
}

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        return app()->basePath($path);
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return Env::get($key, $default);
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return app(Config::class)->get($key, $default);
    }
}

if (!function_exists('view')) {
    function view(string $name, array $data = []): Response
    {
        return new Response(app(View::class)->render($name, $data));
    }
}

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('abort')) {
    function abort(int $status, string $message = '', array $headers = []): never
    {
        throw new HttpException($status, $message, $headers);
    }
}

if (!function_exists('dump_html')) {
    function dump_html(mixed ...$values): void
    {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        $where = ($caller['file'] ?? '') . ':' . ($caller['line'] ?? '');

        $normalize = function (mixed $v) use (&$normalize) {
            return match (true) {
                $v instanceof \JsonSerializable => $normalize($v->jsonSerialize()),
                is_array($v)                    => array_map($normalize, $v),
                default                         => $v,
            };
        };

        foreach ($values as $value) {
            $out = print_r($normalize($value), true);

            if (PHP_SAPI === 'cli') {
                echo $where . PHP_EOL . $out . PHP_EOL;
                continue;
            }

            echo '<pre style="background:#111827;color:#e5e7eb;padding:1rem;margin:1rem;border-radius:8px">'
                . htmlspecialchars($where . "\n\n" . $out, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</pre>';
        }
    }
}

if (!function_exists('ddd')) {
    function ddd(mixed ...$values): never
    {
        dump_html(...$values);

        exit(1);
    }
}

if (!function_exists('session')) {
    function session(?string $key = null, mixed $default = null): mixed
    {
        $session = app(Session::class);

        return $key === null ? $session : $session->get($key, $default);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return app(Session::class)->token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('method_field')) {
    function method_field(string $method): string
    {
        return '<input type="hidden" name="_method" value="' . e(strtoupper($method)) . '">';
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = null): mixed
    {
        return session('_old_input', [])[$key] ?? $default;
    }
}

if (!function_exists('errors')) {
    function errors(): array
    {
        return session('errors', []);
    }
}

if (!function_exists('error')) {
    function error(string $field): ?string
    {
        return errors()[$field][0] ?? null;
    }
}

if (!function_exists('redirect')) {
    function redirect(string $url, int $status = 302): Response
    {
        return Response::redirect($url, $status);
    }
}

if (!function_exists('auth')) {
    function auth(): AuthManager
    {
        return app(AuthManager::class);
    }
}

if (!function_exists('route')) {
    function route(string $name, array $params = []): string
    {
        return app(Router::class)->url($name, $params);
    }
}

if (!function_exists('logger')) {
    /** logger() vraća Logger, logger('poruka') upisuje debug zapis. */
    function logger(?string $message = null, array $context = []): ?Logger
    {
        $logger = app(Logger::class);

        if ($message === null) {
            return $logger;
        }

        $logger->debug($message, $context);

        return null;
    }
}

if (!function_exists('cache')) {
    /** cache() vraća Store, cache('ključ') čita vrijednost. */
    function cache(?string $key = null, mixed $default = null): mixed
    {
        $store = app(Store::class);

        return $key === null ? $store : $store->get($key, $default);
    }
}

if (!function_exists('cache')) {
    /** cache() vraća Store, cache('ključ') čita vrijednost. */
    function cache(?string $key = null, mixed $default = null): mixed
    {
        $store = app(Store::class);

        return $key === null ? $store : $store->get($key, $default);
    }
}

if (!function_exists('event')) {
    /** event(new UserRegistered($user)) ili event('user.deleted', [$id]) */
    function event(string|object $event, array $payload = []): array
    {
        return app(Dispatcher::class)->dispatch($event, $payload);
    }
}

if (!function_exists('dispatch')) {
    /** dispatch(new SendInvoice($invoice)) ili dispatch((new SendInvoice($invoice))->onQueue('mail')->delay(60)) */
    function dispatch(Job $job): string|int
    {
        return app(QueueManager::class)->push($job);
    }
}

if (!function_exists('gate')) {
    function gate(): \River\Core\Auth\Gate
    {
        return app(\River\Core\Auth\Gate::class);
    }
}

if (!function_exists('can')) {
    /** can('update', $note): smije li prijavljeni korisnik. */
    function can(string $ability, mixed ...$arguments): bool
    {
        return gate()->check($ability, ...$arguments);
    }
}

if (!function_exists('authorize')) {
    /** authorize('update', $note): baca 403 ako ne smije. */
    function authorize(string $ability, mixed ...$arguments): void
    {
        gate()->authorize($ability, ...$arguments);
    }
}
