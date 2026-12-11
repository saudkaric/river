<?php

declare(strict_types=1);

namespace River\Core;

use River\Core\Config\Config;
use River\Core\Container\Container;
use River\Core\Exceptions\Handler;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Middleware\Middleware;
use River\Core\Middleware\Pipeline;
use River\Core\Providers\AuthServiceProvider;
use River\Core\Providers\CacheServiceProvider;
use River\Core\Providers\DatabaseServiceProvider;
use River\Core\Providers\EventServiceProvider;
use River\Core\Providers\FilesystemServiceProvider;
use River\Core\Providers\GateServiceProvider;
use River\Core\Providers\LogServiceProvider;
use River\Core\Providers\MailServiceProvider;
use River\Core\Providers\QueueServiceProvider;
use River\Core\Providers\ScheduleServiceProvider;
use River\Core\Providers\ServiceProvider;
use River\Core\Providers\SessionServiceProvider;
use River\Core\Providers\ViewServiceProvider;
use River\Core\Routing\Router;
use River\Core\Support\Env;
use Throwable;

class Application extends Container
{
    private const CORE_PROVIDERS = [
        EventServiceProvider::class,
        CacheServiceProvider::class,
        DatabaseServiceProvider::class,
        SessionServiceProvider::class,
        AuthServiceProvider::class,
        ViewServiceProvider::class,
        LogServiceProvider::class,
        MailServiceProvider::class,
        QueueServiceProvider::class,
        ScheduleServiceProvider::class,
        FilesystemServiceProvider::class,
        GateServiceProvider::class,
    ];

    private static ?self $instance = null;

    private array $middleware = [];

    /** @var ServiceProvider[] */
    private array $providers = [];

    private bool $booted = false;

    public function __construct(private string $basePath)
    {
        self::$instance = $this;

        // bootstrap: ovo mora postojati prije providera
        $this->instance(self::class, $this);
        $this->instance(Container::class, $this);
        $this->instance(Router::class, new Router($this));

        Env::load($this->basePath('.env'));
        $cached = $this->configCachePath();
        $config = is_file($cached) ? new Config(require $cached) : Config::fromDirectory($this->basePath('config'));
        $this->instance(Config::class, $config);

        Request::trustProxies((string) $config->get('app.trusted_proxies', ''));

        $handler = new Handler($this);
        $this->instance(Handler::class, $handler);
        $handler->register();

        foreach ([...self::CORE_PROVIDERS, ...(array) $config->get('app.providers', [])] as $provider) {
            $this->register($provider);
        }

        $this->boot();
    }

    public static function getInstance(): self
    {
        return self::$instance;
    }

    /** php craft config:cache upisuje sve config/ fajlove ovdje; CONFIG_CACHE_PATH je za testove. */
    public function configCachePath(): string
    {
        return $this->basePath((string) Env::get('CONFIG_CACHE_PATH', 'storage/config.cache.php'));
    }

    public function basePath(string $path = ''): string
    {
        return rtrim($this->basePath . '/' . ltrim($path, '/'), '/');
    }

    public function register(string|ServiceProvider $provider): ServiceProvider
    {
        $class = is_string($provider) ? $provider : $provider::class;

        foreach ($this->providers as $existing) {
            if ($existing::class === $class) {
                return $existing;
            }
        }

        $instance = is_string($provider) ? new $provider($this) : $provider;
        $instance->register();
        $this->providers[] = $instance;

        if ($this->booted) {
            $instance->boot();
        }

        return $instance;
    }

    private function boot(): void
    {
        // indeksna petlja jer provider u boot() može registrovati novi provider
        for ($i = 0; $i < count($this->providers); $i++) {
            $this->providers[$i]->boot();
        }

        $this->booted = true;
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
