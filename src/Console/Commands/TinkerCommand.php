<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use Closure;
use JsonSerializable;
use ParseError;
use River\Core\Auth\Auth;
use River\Core\Cache\Cache;
use River\Core\Console\Command;
use River\Core\Database\DB;
use River\Core\Database\Schema\Schema;
use River\Core\Log\Log;
use River\Core\Mail\Mail;
use River\Core\Routing\Route;
use Throwable;

class TinkerCommand extends Command
{
    protected string $name = 'tinker';
    protected string $description = 'Interactive shell (--execute="code" runs a single snippet)';

    private const ALIASES = [
        'DB'     => DB::class,
        'Schema' => Schema::class,
        'Cache'  => Cache::class,
        'Log'    => Log::class,
        'Mail'   => Mail::class,
        'Auth'   => Auth::class,
        'Route'  => Route::class,
    ];

    public function handle(array $args, array $options): int
    {
        $this->registerAliases();

        $scope = ['app' => $this->app];

        if (isset($options['execute']) && is_string($options['execute'])) {
            $this->run($options['execute'], $scope);

            return 0;
        }

        $this->line('River tinker. "help" for hints, "exit" to quit.');
        $this->comment('Database changes are real.');

        $buffer = '';

        while (true) {
            $line = $this->readLine($buffer === '' ? '>>> ' : '... ');

            if ($line === null) {          // Ctrl+D
                echo PHP_EOL;
                break;
            }

            $trimmed = trim($line);

            if ($buffer !== '' && $trimmed === ':c') {   // odustani od višelinijskog unosa
                $buffer = '';
                continue;
            }

            if ($buffer === '') {
                if (in_array($trimmed, ['exit', 'quit', 'q'], true)) {
                    break;
                }

                if ($trimmed === 'help') {
                    $this->help();
                    continue;
                }

                if ($trimmed === '') {
                    continue;
                }
            }

            $buffer .= ($buffer === '' ? '' : "\n") . $line;

            if ($this->isIncomplete($buffer)) {
                continue;
            }

            if (function_exists('readline_add_history')) {
                readline_add_history(str_replace("\n", ' ', $buffer));
            }

            $this->run($buffer, $scope);
            $buffer = '';
        }

        return 0;
    }

    /** User umjesto App\Models\User, DB umjesto River\Core\Database\DB... */
    private function registerAliases(): void
    {
        spl_autoload_register(function (string $class): void {
            if (str_contains($class, '\\')) {
                return;
            }

            if (isset(self::ALIASES[$class])) {
                class_alias(self::ALIASES[$class], $class);

                return;
            }

            foreach (['App\\Models\\', 'App\\'] as $namespace) {
                if (class_exists($namespace . $class)) {
                    class_alias($namespace . $class, $class);

                    return;
                }
            }
        });
    }

    private function readLine(string $prompt): ?string
    {
        if (function_exists('readline')) {
            $line = readline($prompt);

            return $line === false ? null : $line;
        }

        echo $prompt;
        $line = fgets(STDIN);

        return $line === false ? null : rtrim($line, "\r\n");
    }

    /** Nezatvorena zagrada/blok znači da treba čitati sljedeću liniju. */
    private function isIncomplete(string $code): bool
    {
        try {
            token_get_all('<?php ' . $code . ';', TOKEN_PARSE);
        } catch (ParseError $e) {
            return str_contains($e->getMessage(), 'end of file');
        }

        return false;
    }

    private function run(string $code, array &$scope): void
    {
        $isExpression = false;
        $result = null;
        $error = null;

        ob_start();

        try {
            [$isExpression, $result] = $this->execute($code, $scope);
        } catch (Throwable $e) {
            $error = $e;
        }

        $output = (string) ob_get_clean();

        if ($output !== '') {
            echo $output . (str_ends_with($output, "\n") ? '' : "\n");
        }

        if ($error !== null) {
            $where = str_contains($error->getFile(), "eval()'d code")
                ? ''
                : ' (' . $error->getFile() . ':' . $error->getLine() . ')';

            $this->error($error::class . ': ' . $error->getMessage() . $where);

            return;
        }

        if ($isExpression) {
            echo "\033[32m= \033[0m" . $this->format($result) . PHP_EOL;
        }
    }

    /** @return array{0: bool, 1: mixed} [je li izraz, rezultat] */
    private function execute(string $code, array &$scope): array
    {
        $code = trim($code);
        $expression = rtrim($code, "; \t\r\n");

        // jedan izraz => ispiši vrijednost
        if ($expression !== '' && !$this->hasTopLevelSemicolon($expression)) {
            try {
                return [true, $this->evaluate('return ' . $expression . ';', $scope)];
            } catch (ParseError) {
                // nije izraz (echo, foreach, if...), pada na statement
            }
        }

        if (!str_ends_with($code, ';') && !str_ends_with($code, '}')) {
            $code .= ';';
        }

        $this->evaluate($code, $scope);

        return [false, null];
    }

    private function evaluate(string $__code, array &$__scope): mixed
    {
        extract($__scope, EXTR_SKIP);

        $__result = eval($__code);

        foreach (get_defined_vars() as $name => $value) {
            if (!in_array($name, ['__code', '__scope', '__result'], true)) {
                $__scope[$name] = $value;
            }
        }

        return $__result;
    }

    /** ";" izvan zagrada i blokova, pa je to više naredbi, a ne jedan izraz. */
    private function hasTopLevelSemicolon(string $code): bool
    {
        $depth = 0;

        foreach (token_get_all('<?php ' . $code) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                    $depth++;
                }

                continue;
            }

            if ($token === '(' || $token === '[' || $token === '{') {
                $depth++;
            } elseif ($token === ')' || $token === ']' || $token === '}') {
                $depth--;
            } elseif ($token === ';' && $depth <= 0) {
                return true;
            }
        }

        return false;
    }

    private function format(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_string($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR)
                ?: var_export($value, true);
        }

        if ($value instanceof Closure) {
            return 'Closure';
        }

        // nizovi, modeli, Paginator (sve što je JsonSerializable)
        if (is_array($value) || $value instanceof JsonSerializable) {
            $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

            if ($json !== false) {
                return $json;
            }
        }

        $dump = print_r($value, true);

        return mb_strlen($dump) > 2000 ? mb_substr($dump, 0, 2000) . "\n... (truncated)" : $dump;
    }

    private function help(): void
    {
        $this->line('  User::count()                      izraz => ispiše se rezultat');
        $this->line('  $u = User::first()                 varijable ostaju između linija');
        $this->line('  $u->posts                          relacije, helperi (route(), config()...)');
        $this->line('  foreach (...) {                    višelinijski unos, ":c" ga poništi');
        $this->line('  exit / Ctrl+D                      izlaz');
        $this->line('Kratka imena: modeli iz App\Models, DB, Cache, Log, Mail, Auth, Schema, Route. $app je aplikacija.');
    }
}
