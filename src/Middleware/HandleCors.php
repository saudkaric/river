<?php

declare(strict_types=1);

namespace River\Core\Middleware;

use Closure;
use River\Core\Config\Config;
use River\Core\Container\Container;
use River\Core\Exceptions\Handler;
use River\Core\Http\Request;
use River\Core\Http\Response;
use Throwable;

/**
 * Globalni middleware: mora biti prvi, jer preflight (OPTIONS) odgovara prije rutiranja,
 * a CORS headeri se dodaju i na greške (404, 429, 500...) da ih browser smije pročitati.
 */
class HandleCors implements Middleware
{
    public function __construct(private Config $config, private Container $container) {}

    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->header('Origin');

        if ($origin === null || $origin === '' || !$this->pathMatches($request->uri())) {
            return $next($request);
        }

        $allowed = $this->originAllowed($origin);

        if ($this->isPreflight($request)) {
            // origin nije dozvoljen => bez CORS headera, browser sam blokira zahtjev
            return $allowed
                ? $this->preflight($request, $origin)
                : new Response('', 403);
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            // greška se ovdje pretvara u odgovor da bi dobila CORS headere
            $response = $this->container->make(Handler::class)->render($e, $request);
        }

        return $allowed ? $this->decorate($response, $origin) : $response;
    }

    private function isPreflight(Request $request): bool
    {
        return $request->method() === 'OPTIONS' && $request->header('Access-Control-Request-Method') !== null;
    }

    private function preflight(Request $request, string $origin): Response
    {
        $response = new Response('', 204);

        $methods = (array) $this->config->get('cors.allowed_methods', []);
        $headers = (array) $this->config->get('cors.allowed_headers', []);

        $response->header(
            'Access-Control-Allow-Methods',
            in_array('*', $methods, true)
                ? (string) $request->header('Access-Control-Request-Method')
                : implode(', ', $methods)
        );

        $requested = (string) $request->header('Access-Control-Request-Headers', '');

        if (in_array('*', $headers, true)) {
            if ($requested !== '') {
                $response->header('Access-Control-Allow-Headers', $requested);
            }
        } elseif ($headers !== []) {
            $response->header('Access-Control-Allow-Headers', implode(', ', $headers));
        }

        $maxAge = (int) $this->config->get('cors.max_age', 0);

        if ($maxAge > 0) {
            $response->header('Access-Control-Max-Age', (string) $maxAge);
        }

        $this->addVary($response, 'Access-Control-Request-Method, Access-Control-Request-Headers');

        return $this->decorate($response, $origin, withExposed: false);
    }

    private function decorate(Response $response, string $origin, bool $withExposed = true): Response
    {
        $credentials = (bool) $this->config->get('cors.supports_credentials', false);
        $wildcard = in_array('*', (array) $this->config->get('cors.allowed_origins', []), true);

        // sa credentials se '*' ne smije slati, nego tačan origin
        if ($wildcard && !$credentials) {
            $response->header('Access-Control-Allow-Origin', '*');
        } else {
            $response->header('Access-Control-Allow-Origin', $origin);
            $this->addVary($response, 'Origin');
        }

        if ($credentials) {
            $response->header('Access-Control-Allow-Credentials', 'true');
        }

        $exposed = (array) $this->config->get('cors.exposed_headers', []);

        if ($withExposed && $exposed !== []) {
            $response->header('Access-Control-Expose-Headers', implode(', ', $exposed));
        }

        return $response;
    }

    private function addVary(Response $response, string $value): void
    {
        $existing = null;

        foreach ($response->getHeaders() as $name => $current) {
            if (strcasecmp((string) $name, 'Vary') === 0) {
                $existing = (string) $current;
            }
        }

        $response->header('Vary', $existing === null || $existing === '' ? $value : $existing . ', ' . $value);
    }

    private function pathMatches(string $uri): bool
    {
        $path = ltrim($uri, '/');

        foreach ((array) $this->config->get('cors.paths', []) as $pattern) {
            if (fnmatch((string) $pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    private function originAllowed(string $origin): bool
    {
        foreach ((array) $this->config->get('cors.allowed_origins', []) as $pattern) {
            if ($pattern === '*' || strcasecmp((string) $pattern, $origin) === 0) {
                return true;
            }

            if (str_contains((string) $pattern, '*') && fnmatch(strtolower((string) $pattern), strtolower($origin))) {
                return true;
            }
        }

        return false;
    }
}
