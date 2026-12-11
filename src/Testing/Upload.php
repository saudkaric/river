<?php

declare(strict_types=1);

namespace River\Core\Testing;

use River\Core\Http\UploadedFile;

/**
 * Pravi stvarne privremene fajlove za testove:
 *   Upload::image('a.png'), Upload::pdf('a.pdf', 100), Upload::text('a.txt', 'sadržaj'), Upload::make('x.bin', $bytes)
 * (drugi argument je veličina u KB)
 * Tip fajla određuje sadržaj (kao i u produkciji), ne ime.
 */
class Upload
{
    /** 1x1 PNG */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public static function make(string $name, string $contents, ?string $clientMime = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'river-upload-');
        file_put_contents($path, $contents);

        register_shutdown_function(static fn() => is_file($path) && @unlink($path));

        return UploadedFile::forTest($path, $name, $clientMime);
    }

    /** $kilobytes = željena veličina (dopunjava se nulama iza PNG-a, koji ga i dalje prepoznaje kao PNG) */
    public static function image(string $name = 'image.png', int $kilobytes = 0): UploadedFile
    {
        return self::make($name, self::pad((string) base64_decode(self::PNG), $kilobytes, "\0"), 'image/png');
    }

    public static function pdf(string $name = 'doc.pdf', int $kilobytes = 0): UploadedFile
    {
        return self::make($name, self::pad("%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n", $kilobytes, ' '), 'application/pdf');
    }

    public static function text(string $name = 'note.txt', string $contents = 'hello', int $kilobytes = 0): UploadedFile
    {
        return self::make($name, self::pad($contents, $kilobytes, ' '), 'text/plain');
    }

    private static function pad(string $bytes, int $kilobytes, string $fill): string
    {
        $missing = $kilobytes * 1024 - strlen($bytes);

        return $missing > 0 ? $bytes . str_repeat($fill, $missing) : $bytes;
    }
}
