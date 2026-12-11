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

    /**
     * Šalje fajl sa diska kao odgovor. Cijeli sadržaj ide u memoriju, pa je za fajlove do nekoliko MB.
     * $inline = true prikazuje u pregledniku (slike, PDF); inače se preuzima. nosniff sprječava da browser "pogodi" drugi tip.
     */
    public static function file(string $path, ?string $name = null, ?string $mime = null, bool $inline = false): static
    {
        $contents = is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw new \River\Core\Exceptions\HttpException(404, 'File not found.');
        }

        $name = trim(preg_replace('#[\x00-\x1F\x7F"\\\\/]#u', '_', $name ?? basename($path)) ?? '');
        $name = $name === '' ? 'file' : $name;
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name);

        return new static($contents, 200, [
            'Content-Type'           => $mime ?? ((($m = (new \finfo(FILEINFO_MIME_TYPE))->file($path)) !== false) ? $m : 'application/octet-stream'),
            'Content-Length'         => (string) strlen($contents),
            'Content-Disposition'    => ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private',
        ]);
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
