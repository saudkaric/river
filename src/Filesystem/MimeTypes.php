<?php

declare(strict_types=1);

namespace River\Core\Filesystem;

/** Mali, namjerno ograničen popis tipova: ono što aplikacija prima, ne cijeli IANA registar. */
final class MimeTypes
{
    /** ekstenzija => prihvatljivi MIME tipovi (kako ih prepoznaje finfo, po sadržaju) */
    private const BY_EXTENSION = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
        'txt'  => ['text/plain'],
        'md'   => ['text/plain', 'text/markdown', 'text/x-markdown'],
        'csv'  => ['text/csv', 'text/plain', 'application/csv'],
        'json' => ['application/json', 'text/plain'],
        'zip'  => ['application/zip'],
    ];

    /** MIME => ekstenzija pod kojom se fajl čuva */
    private const CANONICAL = [
        'image/jpeg'       => 'jpg',
        'image/png'        => 'png',
        'image/gif'        => 'gif',
        'image/webp'       => 'webp',
        'application/pdf'  => 'pdf',
        'text/plain'       => 'txt',
        'text/markdown'    => 'md',
        'text/x-markdown'  => 'md',
        'text/csv'         => 'csv',
        'application/csv'  => 'csv',
        'application/json' => 'json',
        'application/zip'  => 'zip',
    ];

    /** SVG namjerno nije slika: može nositi skripte. */
    public const IMAGES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /** @return string[] */
    public static function forExtension(string $extension): array
    {
        return self::BY_EXTENSION[strtolower(ltrim($extension, '.'))] ?? [];
    }

    public static function extensionFor(string $mime): ?string
    {
        return self::CANONICAL[strtolower($mime)] ?? null;
    }

    public static function isImage(string $mime): bool
    {
        return in_array(strtolower($mime), self::IMAGES, true);
    }
}
