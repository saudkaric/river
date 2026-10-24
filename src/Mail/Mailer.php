<?php

declare(strict_types=1);

namespace River\Core\Mail;

use InvalidArgumentException;
use River\Core\Config\Config;
use River\Core\View\View;
use RuntimeException;

class Mailer
{
    public function __construct(private Config $config, private View $view) {}

    /** @param array<int, array{0: string, 1: ?string}> $to  [[adresa, ime], ...] */
    public function send(array $to, Mailable $mailable): void
    {
        if ($to === []) {
            throw new InvalidArgumentException('No recipients.');
        }

        $mailable->build();

        if ($mailable->viewName === null) {
            throw new RuntimeException($mailable::class . ' has no view. Call ->view() inside build().');
        }

        $html = $this->view->render($mailable->viewName, $mailable->viewData);
        $text = $this->htmlToText($html);

        [$fromAddress, $fromName] = $mailable->sender ?? [
            $this->config->get('mail.from.address'),
            $this->config->get('mail.from.name'),
        ];

        $subject = $mailable->subjectText ?? (string) $this->config->get('app.name', 'River');

        $recipients = [];
        $toHeader = [];

        foreach ($to as [$address, $name]) {
            $recipients[] = $this->cleanAddress($address);
            $toHeader[] = $this->formatAddress($address, $name);
        }

        $from = $this->cleanAddress((string) $fromAddress);
        $boundary = 'b' . bin2hex(random_bytes(12));

        $headers = implode("\r\n", [
            'Date: ' . date('r'),
            'From: ' . $this->formatAddress($from, $fromName),
            'To: ' . implode(', ', $toHeader),
            'Subject: ' . $this->encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@'), 1) . '>',
            'MIME-Version: 1.0',
            "Content-Type: multipart/alternative; boundary=\"$boundary\"",
        ]);

        $body = "--$boundary\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($text))
            . "--$boundary\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html))
            . "--$boundary--\r\n";

        $transport = new SmtpTransport(
            (string) $this->config->get('mail.host'),
            (int) $this->config->get('mail.port'),
            $this->config->get('mail.username'),
            $this->config->get('mail.password'),
            $this->config->get('mail.encryption') ?: null,
        );

        $transport->send($from, $recipients, $headers . "\r\n\r\n" . $body);
    }

    private function cleanAddress(string $address): string
    {
        $address = trim($address);

        // FILTER_VALIDATE_EMAIL odbija i CR/LF, što sprječava header injection
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException("Invalid email address [$address].");
        }

        return $address;
    }

    private function formatAddress(string $address, ?string $name = null): string
    {
        $address = $this->cleanAddress($address);
        $name = trim(str_replace(["\r", "\n", '"', '\\'], '', (string) $name));

        if ($name === '') {
            return $address;
        }

        $display = preg_match('/[^\x20-\x7E]/', $name) ? $this->encodeHeader($name) : '"' . $name . '"';

        return "$display <$address>";
    }

    private function encodeHeader(string $value): string
    {
        $value = str_replace(["\r", "\n"], '', $value);

        return preg_match('/[^\x20-\x7E]/', $value)
            ? mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n")
            : $value;
    }

    private function htmlToText(string $html): string
    {
        $html = preg_replace('#<(style|script|head)\b.*?</\1>#is', '', $html);
        $html = preg_replace('#<a\s[^>]*href="([^"]*)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html);
        $html = preg_replace('#<br\s*/?>|</(p|div|h[1-6]|li|tr)>#i', "\n", $html);

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace("/\n\s*\n+/", "\n\n", $text);

        return trim($text);
    }
}
