<?php

declare(strict_types=1);

namespace River\Core\Http;

use River\Core\Session\Session;

class Response
{
    public function __construct(
        private string $content = '',
        private int $status = 200,
        private array $headers = [],
    ) {}

    public static function json(mixed $data, int $status = 200): static
    {
        return new static(
            json_encode($data, JSON_UNESCAPED_UNICODE),
            $status,
            ['Content-Type' => 'application/json'],
        );
    }

    public static function redirect(string $url, int $status = 302): static
    {
        return new static('', $status, ['Location' => $url]);
    }

    public function header(string $name, string $value): static
    {
        $this->headers[$name] = $value;

        return $this;
    }

    /** Flash podatak u sesiju, vidljiv u sljedećem requestu. */
    public function with(string $key, mixed $value): static
    {
        app(Session::class)->flash($key, $value);

        return $this;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);

            foreach ($this->headers as $name => $value) {
                header("$name: $value");
            }
        }

        echo $this->content;
    }

    public function getContent(): string  { return $this->content; }
    public function getStatusCode(): int  { return $this->status; }
    public function getHeaders(): array   { return $this->headers; }
}
