<?php

declare(strict_types=1);

namespace River\Core;

use Throwable;
use River\Core\Config\Config;
use River\Core\Container\Container;
use River\Core\Database\Connection;
use River\Core\Exceptions\Handler;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Middleware\Middleware;
use River\Core\Middleware\Pipeline;
use River\Core\Routing\Router;
use River\Core\Session\Session;
use River\Core\Support\Env;
use River\Core\View\View;
use River\Core\Auth\AuthManager;
use River\Core\Log\Logger;
use River\Core\Mail\Mailer;
use River\Core\Cache\FileStore;
use River\Core\Cache\Store;


class Application extends Container
{
    private static ?self $instance = null;
    private array $middleware = [];

    public function __construct(private string $basePath)
    {
        self::$instance = $this;

        $this->instance(self::class, $this);
        $this->instance(Container::class, $this);
        $this->instance(Router::class, new Router($this));

        Env::load($this->basePath('.env'));
        $this->instance(Config::class, Config::fromDirectory($this->basePath('config')));

        $handler = new Handler($this);
        $this->instance(Handler::class, $handler);
        $handler->register();

        $this->singleton(View::class, fn() => new View(
            $this->basePath('resources/views'),
            $this->basePath('storage/views'),
        ));

        $this->singleton(Connection::class, function () {
            $config = $this->make(Config::class);
            $name = $config->get('database.default');

            return new Connection($config->get("database.connections.$name"));
        });

        $this->singleton(Session::class, fn() => new Session(
            $this->basePath('storage/sessions'),
            str_starts_with((string) config('app.url', ''), 'https://'),
        ));

        $this->singleton(AuthManager::class, fn() => new AuthManager(
            $this->make(Session::class),
            $this->make(Config::class),
        ));

        $this->singleton(Logger::class, function () {
            $config = $this->make(Config::class);

            return new Logger(
                (string) $config->get('logging.path'),
                (string) $config->get('logging.level', 'debug'),
                (string) $config->get('app.env', 'production'),
            );
        });

        $this->singleton(Mailer::class, fn() => new Mailer(
            $this->make(Config::class),
            $this->make(View::class),
        ));

        $this->singleton(Store::class, fn() => new FileStore(
            (string) $this->make(Config::class)->get('cache.path')
        ));
    }

    public static function getInstance(): self
    {
        return self::$instance;
    }

    public function basePath(string $path = ''): string
    {
        return rtrim($this->basePath . '/' . ltrim($path, '/'), '/');
    }

    public function router(): Router
    {
        return $this->make(Router::class);
    }

    public function middleware(string|Middleware $middleware): static
    {
        $this->middleware[] = $middleware;

        return $this;
    }

    public function handle(Request $request): Response
    {
        $this->instance(Request::class, $request);

        try {
            return (new Pipeline($this))->send(
                $request,
                $this->middleware,
                fn(Request $request) => $this->router()->dispatch($request)
            );
        } catch (Throwable $e) {
            return $this->make(Handler::class)->render($e, $request);
        }
    }
}
