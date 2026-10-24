<?php

declare(strict_types=1);

namespace River\Core\Log;

use InvalidArgumentException;
use Stringable;
use Throwable;

class Logger
{
    private const LEVELS = [
        'debug' => 100, 'info' => 200, 'notice' => 250, 'warning' => 300,
        'error' => 400, 'critical' => 500, 'alert' => 550, 'emergency' => 600,
    ];

    public function __construct(
        private string $path,
        private string $minLevel = 'debug',
        private string $channel = 'local',
    ) {
        if (!isset(self::LEVELS[$minLevel])) {
            throw new InvalidArgumentException("Invalid log level [$minLevel].");
        }
    }

    public function log(string $level, string|Stringable $message, array $context = []): void
    {
        if (!isset(self::LEVELS[$level])) {
            throw new InvalidArgumentException("Invalid log level [$level].");
        }

        if (self::LEVELS[$level] < self::LEVELS[$this->minLevel]) {
            return;
        }

        $exception = $context['exception'] ?? null;
        unset($context['exception']);

        // novi redovi u poruci bi omogućili podmetanje lažnih log linija
        $message = preg_replace('/\R/', ' ', $this->interpolate((string) $message, $context));

        $line = sprintf('[%s] %s.%s: %s', date('Y-m-d H:i:s'), $this->channel, strtoupper($level), $message);

        if ($exception instanceof Throwable) {
            $line .= sprintf(
                ' | %s: %s in %s:%d',
                $exception::class,
                preg_replace('/\R/', ' ', $exception->getMessage()),
                $exception->getFile(),
                $exception->getLine()
            );
        }

        if ($context !== []) {
            $line .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }

        $dir = dirname($this->path);

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        file_put_contents($this->path, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /** "User {id} logged in" + ['id' => 5] => "User 5 logged in" */
    private function interpolate(string $message, array $context): string
    {
        $replace = [];

        foreach ($context as $key => $value) {
            if (is_scalar($value) || $value === null || $value instanceof Stringable) {
                $replace['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr($message, $replace);
    }

    public function debug(string|Stringable $message, array $context = []): void     { $this->log('debug', $message, $context); }
    public function info(string|Stringable $message, array $context = []): void      { $this->log('info', $message, $context); }
    public function notice(string|Stringable $message, array $context = []): void    { $this->log('notice', $message, $context); }
    public function warning(string|Stringable $message, array $context = []): void   { $this->log('warning', $message, $context); }
    public function error(string|Stringable $message, array $context = []): void     { $this->log('error', $message, $context); }
    public function critical(string|Stringable $message, array $context = []): void  { $this->log('critical', $message, $context); }
    public function alert(string|Stringable $message, array $context = []): void     { $this->log('alert', $message, $context); }
    public function emergency(string|Stringable $message, array $context = []): void { $this->log('emergency', $message, $context); }
}
