<?php

declare(strict_types=1);

namespace River\Core\Exceptions;

use ErrorException;
use River\Core\Application;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Session\Session;
use River\Core\Validation\ValidationException;
use River\Core\View\View;
use Throwable;

class Handler
{
    private const PHRASES = [
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        419 => 'Page Expired',
        422 => 'Unprocessable Content',
        429 => 'Too Many Requests',
        500 => 'Server Error',
        503 => 'Service Unavailable',
    ];

    private int $baseObLevel;

    public function __construct(private Application $app)
    {
        // u CLI-ju (PHPUnit) buferi otvoreni prije aplikacije nisu naši, pa ih ne diramo
        $this->baseObLevel = PHP_SAPI === 'cli' ? ob_get_level() : 0;
    }

    /** Hvata sve: warninge, neuhvaćene exceptione i fatalne greške. */
    public function register(): void
    {
        error_reporting(E_ALL);

        set_error_handler(function (int $level, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $level)) {
                return false;
            }

            throw new ErrorException($message, 0, $level, $file, $line);
        });

        if (PHP_SAPI === 'cli') {
            ini_set('display_errors', '1');

            return;
        }

        ini_set('display_errors', '0');

        set_exception_handler(
            fn(Throwable $e) => $this->render($e, Request::capture())->send()
        );

        register_shutdown_function(function () {
            $error = error_get_last();

            if ($error === null || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                return;
            }

            $e = new ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line']);
            $this->render($e, Request::capture())->send();
        });
    }

    public function render(Throwable $e, Request $request): Response
    {
        while (ob_get_level() > $this->baseObLevel) {
            ob_end_clean();
        }

        if ($e instanceof ValidationException) {
            return $this->validationResponse($e, $request);
        }

        $this->report($e);

        $isHttp  = $e instanceof HttpException;
        $status  = $isHttp ? $e->status() : 500;
        $headers = $isHttp ? $e->headers() : [];
        $debug   = $this->debug();

        $message = match (true) {
            $isHttp => $e->getMessage() ?: $this->phrase($status),
            $debug  => $e->getMessage(),
            default => $this->phrase($status),
        };

        if ($request->expectsJson()) {
            $payload = ['message' => $message];

            if ($debug && !$isHttp) {
                $payload += [
                    'exception' => $e::class,
                    'file'      => $e->getFile(),
                    'line'      => $e->getLine(),
                    'trace'     => array_slice(explode("\n", $e->getTraceAsString()), 0, 20),
                ];
            }

            $response = Response::json($payload, $status);
        } elseif ($debug && !$isHttp) {
            $response = new Response($this->debugPage($e, $request), 500, ['Content-Type' => 'text/html; charset=utf-8']);
        } else {
            $response = new Response($this->errorPage($status, $message), $status, ['Content-Type' => 'text/html; charset=utf-8']);
        }

        foreach ($headers as $name => $value) {
            $response->header($name, $value);
        }

        return $response;
    }

    private function validationResponse(ValidationException $e, Request $request): Response
    {
        if ($request->expectsJson()) {
            return Response::json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        }

        $session = $this->app->make(Session::class);
        $session->start();
        $session->flash('errors', $e->errors());
        $session->flash('_old_input', $request->except(['password', 'password_confirmation', '_token', '_method']));

        return Response::redirect($this->previousUrl($request));
    }

    /** Vraća na prethodnu stranicu, ali samo ako je s našeg hosta (bez open redirecta). */
    private function previousUrl(Request $request): string
    {
        $referer = parse_url((string) $request->header('Referer', ''));
        $host = parse_url('//' . $request->header('Host', ''), PHP_URL_HOST);

        if (isset($referer['host']) && $referer['host'] === $host) {
            return '/' . ltrim($referer['path'] ?? '/', '/')
                . (isset($referer['query']) ? '?' . $referer['query'] : '');
        }

        return '/';
    }

    private function debug(): bool
    {
        try {
            return (bool) config('app.debug', false);
        } catch (Throwable) {
            return false;
        }
    }

    private function phrase(int $status): string
    {
        return self::PHRASES[$status] ?? 'Error';
    }

    private function report(Throwable $e): void
    {
        if ($e instanceof HttpException && $e->status() < 500) {
            return;
        }

        $dir = $this->app->basePath('storage/logs');

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        error_log(sprintf(
            "[%s] %s: %s in %s:%d\n%s\n\n",
            date('Y-m-d H:i:s'),
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        ), 3, $dir . '/app.log');
    }

    /** Produkcijska stranica: errors/{status} -> errors/default -> običan tekst. */
    private function errorPage(int $status, string $message): string
    {
        try {
            $view = $this->app->make(View::class);

            foreach (["errors.$status", 'errors.default'] as $name) {
                if ($view->exists($name)) {
                    return $view->render($name, compact('status', 'message'));
                }
            }
        } catch (Throwable) {
            // pada na običan tekst
        }

        return "$status $message";
    }

    private function debugPage(Throwable $e, Request $request): string
    {
        $class   = e($e::class);
        $message = e($e->getMessage());
        $where   = e($e->getFile()) . ':' . $e->getLine();
        $req     = e($request->method() . ' ' . $request->uri());
        $snippet = $this->snippet($e->getFile(), $e->getLine());

        $frames = '';
        foreach ($e->getTrace() as $f) {
            $call  = ($f['class'] ?? '') . ($f['type'] ?? '') . $f['function'] . '()';
            $place = isset($f['file']) ? e($f['file']) . ':' . $f['line'] : '[internal]';
            $frames .= '<li><b>' . e($call) . '</b><br><small>' . $place . '</small></li>';
        }

        return <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
        <meta charset="UTF-8">
        <title>{$class}</title>
        <style>
            body { font: 15px/1.5 system-ui, sans-serif; background: #111827; color: #e5e7eb; margin: 0; padding: 2rem; }
            .box { max-width: 1000px; margin: 0 auto; }
            .tag { color: #f87171; font-size: 13px; text-transform: uppercase; letter-spacing: .05em; }
            h1 { margin: .2rem 0 .5rem; font-size: 1.6rem; word-break: break-word; }
            .meta { color: #9ca3af; margin-bottom: 1.5rem; word-break: break-all; }
            .code { background: #0b1020; border-radius: 8px; padding: .75rem 0; overflow-x: auto; font: 13px/1.6 ui-monospace, monospace; }
            .code div { white-space: pre; padding: 0 1rem; }
            .code .hl { background: #7f1d1d; }
            .code .n { display: inline-block; width: 3rem; color: #6b7280; user-select: none; }
            h2 { margin-top: 2rem; font-size: 1.1rem; }
            ol { padding-left: 1.5rem; }
            li { margin-bottom: .6rem; word-break: break-all; }
            small { color: #9ca3af; }
        </style>
        </head>
        <body>
        <div class="box">
            <div class="tag">{$class}</div>
            <h1>{$message}</h1>
            <div class="meta">{$req}<br>{$where}</div>
            <div class="code">{$snippet}</div>
            <h2>Stack trace</h2>
            <ol>{$frames}</ol>
        </div>
        </body>
        </html>
        HTML;
    }

    private function snippet(string $file, int $line, int $radius = 6): string
    {
        if (!is_file($file)) {
            return '';
        }

        $lines = file($file);
        $start = max($line - $radius, 1);
        $end   = min($line + $radius, count($lines));
        $html  = '';

        for ($i = $start; $i <= $end; $i++) {
            $text = e(rtrim($lines[$i - 1])) ?: ' ';
            $html .= '<div class="' . ($i === $line ? 'hl' : '') . '"><span class="n">' . $i . '</span>' . $text . '</div>';
        }

        return $html;
    }
}
