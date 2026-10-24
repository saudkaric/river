<?php

declare(strict_types=1);

namespace River\Core\Mail;

use RuntimeException;

class SmtpTransport
{
    public function __construct(
        private string $host,
        private int $port,
        private ?string $username = null,
        private ?string $password = null,
        private ?string $encryption = null,
        private int $timeout = 10,
    ) {}

    /** @param string[] $recipients */
    public function send(string $from, array $recipients, string $data): void
    {
        $scheme = $this->encryption === 'ssl' ? 'ssl' : 'tcp';

        $socket = @stream_socket_client("$scheme://{$this->host}:{$this->port}", $errno, $errstr, $this->timeout);

        if ($socket === false) {
            throw new RuntimeException("SMTP connection to {$this->host}:{$this->port} failed: $errstr ($errno)");
        }

        stream_set_timeout($socket, $this->timeout);

        try {
            $this->expect($socket, [220], 'connect');
            $this->command($socket, 'EHLO localhost', [250]);

            if ($this->encryption === 'tls') {
                $this->command($socket, 'STARTTLS', [220]);

                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('SMTP: could not enable TLS.');
                }

                $this->command($socket, 'EHLO localhost', [250]);
            }

            if ($this->username !== null && $this->username !== '') {
                $this->command($socket, 'AUTH LOGIN', [334]);
                $this->command($socket, base64_encode($this->username), [334], 'auth');
                $this->command($socket, base64_encode((string) $this->password), [235], 'auth');
            }

            $this->command($socket, "MAIL FROM:<$from>", [250]);

            foreach ($recipients as $recipient) {
                $this->command($socket, "RCPT TO:<$recipient>", [250, 251]);
            }

            $this->command($socket, 'DATA', [354]);

            $data = preg_replace('/\r\n|\r|\n/', "\r\n", $data);
            $data = preg_replace('/^\./m', '..', $data);   // dot-stuffing

            fwrite($socket, $data . "\r\n.\r\n");
            $this->expect($socket, [250], 'message body');

            @fwrite($socket, "QUIT\r\n");
        } finally {
            fclose($socket);
        }
    }

    private function command($socket, string $command, array $expected, string $label = ''): string
    {
        fwrite($socket, $command . "\r\n");

        return $this->expect($socket, $expected, $label !== '' ? $label : (string) strtok($command, ' '));
    }

    private function expect($socket, array $expected, string $label): string
    {
        $response = '';

        while (($line = fgets($socket, 1024)) !== false) {
            $response .= $line;

            if (!isset($line[3]) || $line[3] === ' ') {
                break;
            }
        }

        if ($response === '') {
            throw new RuntimeException("SMTP: no response ($label).");
        }

        if (!in_array((int) substr($response, 0, 3), $expected, true)) {
            throw new RuntimeException("SMTP error at $label: " . trim($response));
        }

        return $response;
    }
}
