<?php

declare(strict_types=1);

namespace River\Core\Http;

use River\Core\Filesystem\MimeTypes;
use River\Core\Filesystem\Storage;
use RuntimeException;

/**
 * Fajl iz multipart forme. Ništa što dolazi od klijenta (ime, MIME iz zaglavlja) se ne uzima zdravo za gotovo:
 * tip se određuje iz sadržaja, a čuva se pod slučajnim imenom i ekstenzijom koja odgovara tipu.
 */
class UploadedFile
{
    private ?string $detectedMime = null;

    public function __construct(
        private string $path,
        private string $originalName,
        private ?string $clientMime = null,
        private int $error = UPLOAD_ERR_OK,
        private ?int $size = null,
        private bool $test = false,   // test: preskače is_uploaded_file()
    ) {}

    /**
     * Pretvara $_FILES u UploadedFile objekte (uključujući name[] nizove). Polja bez odabranog fajla se izostavljaju.
     *
     * @return array<string, UploadedFile|array>
     */
    public static function fromGlobals(array $files): array
    {
        $result = [];

        foreach ($files as $key => $entry) {
            $converted = self::convert($entry['name'] ?? null, $entry['type'] ?? null, $entry['tmp_name'] ?? null, $entry['error'] ?? null, $entry['size'] ?? null);

            if ($converted !== null && $converted !== []) {
                $result[$key] = $converted;
            }
        }

        return $result;
    }

    private static function convert(mixed $name, mixed $type, mixed $tmp, mixed $error, mixed $size): UploadedFile|array|null
    {
        if (is_array($name)) {
            $items = [];

            foreach (array_keys($name) as $i) {
                $item = self::convert($name[$i], $type[$i] ?? null, $tmp[$i] ?? null, $error[$i] ?? null, $size[$i] ?? null);

                if ($item !== null && $item !== []) {
                    $items[$i] = $item;
                }
            }

            return $items;
        }

        $error = (int) $error;

        if ($error === UPLOAD_ERR_NO_FILE || !is_string($name)) {
            return null;
        }

        return new static((string) $tmp, $name, is_string($type) ? $type : null, $error, is_numeric($size) ? (int) $size : null);
    }

    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK
            && is_file($this->path)
            && ($this->test || is_uploaded_file($this->path));
    }

    public function error(): int
    {
        return $this->error;
    }

    public function errorMessage(): string
    {
        return match ($this->error) {
            UPLOAD_ERR_OK         => 'No error.',
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE  => 'The file is larger than the server allows.',
            UPLOAD_ERR_PARTIAL    => 'The file was only partially uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server has no temporary folder for uploads.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the file.',
            default               => 'The file could not be uploaded.',
        };
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Ime koje je poslao klijent, očišćeno od putanje i kontrolnih znakova. Samo za prikaz, nikad za čuvanje. */
    public function clientName(): string
    {
        $name = basename(str_replace('\\', '/', $this->originalName));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);

        return $name === '' ? 'file' : mb_substr($name, 0, 255);
    }

    public function size(): int
    {
        return $this->size ?? (is_file($this->path) ? (int) filesize($this->path) : 0);
    }

    /** MIME tip određen iz sadržaja (finfo), ne iz zaglavlja koje šalje klijent. */
    public function mimeType(): string
    {
        if ($this->detectedMime !== null) {
            return $this->detectedMime;
        }

        $mime = is_file($this->path) ? (new \finfo(FILEINFO_MIME_TYPE))->file($this->path) : false;

        return $this->detectedMime = is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
    }

    public function clientMimeType(): ?string
    {
        return $this->clientMime;
    }

    /** Ekstenzija koja odgovara stvarnom sadržaju (png za PNG, bez obzira kako se fajl zvao), ili null. */
    public function extension(): ?string
    {
        return MimeTypes::extensionFor($this->mimeType());
    }

    public function isImage(): bool
    {
        return MimeTypes::isImage($this->mimeType());
    }

    /** Slučajno ime + ekstenzija prema sadržaju. */
    public function hashName(): string
    {
        $extension = $this->extension();

        return bin2hex(random_bytes(20)) . ($extension !== null ? ".$extension" : '');
    }

    public function contents(): string
    {
        $contents = is_file($this->path) ? file_get_contents($this->path) : false;

        if ($contents === false) {
            throw new RuntimeException('Cannot read the uploaded file.');
        }

        return $contents;
    }

    /** Čuva pod slučajnim imenom: $file->store('avatars', 'public') => "avatars/ab12....png" */
    public function store(string $directory = '', ?string $disk = null): string|false
    {
        return Storage::disk($disk)->putFile($directory, $this);
    }

    public function storeAs(string $directory, string $name, ?string $disk = null): string|false
    {
        return Storage::disk($disk)->putFile($directory, $this, $name);
    }

    /** Za testove: pravi UploadedFile od postojećeg fajla. */
    public static function forTest(string $path, string $originalName, ?string $clientMime = null): static
    {
        return new static($path, $originalName, $clientMime, UPLOAD_ERR_OK, null, true);
    }
}
