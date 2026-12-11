<?php

declare(strict_types=1);

namespace River\Core\Support;

use InvalidArgumentException;

/** Mali generator lažnih podataka za factories i seedere (bez vanjskih paketa). */
class Faker
{
    private const FIRST = ['Amar', 'Lejla', 'Emir', 'Selma', 'Tarik', 'Amra', 'Haris', 'Mia', 'Adnan', 'Naida', 'Kenan', 'Ema', 'Dino', 'Sara', 'Faris', 'Lana'];
    private const LAST = ['Hodžić', 'Begić', 'Kovač', 'Delić', 'Mujić', 'Softić', 'Babić', 'Zukić', 'Hadžić', 'Ibrahimović', 'Selimović', 'Omerović'];
    private const WORDS = [
        'river', 'note', 'plan', 'task', 'project', 'idea', 'draft', 'review', 'meeting', 'budget', 'travel', 'list', 'report', 'goal',
        'update', 'design', 'build', 'test', 'launch', 'family', 'work', 'weekend', 'garden', 'book', 'music', 'coffee', 'morning',
        'reminder', 'invoice', 'call', 'email', 'schedule', 'research', 'summary', 'ticket', 'deadline', 'checklist', 'backup', 'server', 'release',
    ];

    private static int $unique = 0;

    public function firstName(): string { return $this->randomElement(self::FIRST); }
    public function lastName(): string  { return $this->randomElement(self::LAST); }
    public function name(): string      { return $this->firstName() . ' ' . $this->lastName(); }

    /** Jedinstven u procesu: ime.prezime.N@example.test */
    public function email(): string
    {
        $slug = $this->slug($this->firstName() . ' ' . $this->lastName());

        return $slug . '.' . ++self::$unique . '@example.test';
    }

    public function word(): string { return $this->randomElement(self::WORDS); }

    public function words(int $count = 3): string
    {
        $out = [];

        for ($i = 0; $i < $count; $i++) {
            $out[] = $this->word();
        }

        return implode(' ', $out);
    }

    public function sentence(int $words = 6): string
    {
        return ucfirst($this->words($words)) . '.';
    }

    public function paragraph(int $sentences = 3): string
    {
        $out = [];

        for ($i = 0; $i < $sentences; $i++) {
            $out[] = $this->sentence($this->numberBetween(4, 10));
        }

        return implode(' ', $out);
    }

    public function slug(string $text): string
    {
        $text = strtolower(strtr($text, ['č' => 'c', 'ć' => 'c', 'ž' => 'z', 'š' => 's', 'đ' => 'dj', 'Č' => 'c', 'Ć' => 'c', 'Ž' => 'z', 'Š' => 's', 'Đ' => 'dj']));

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');
    }

    public function numberBetween(int $min = 0, int $max = 100): int
    {
        return random_int($min, $max);
    }

    /** $chance = vjerovatnoća za true u procentima. */
    public function boolean(int $chance = 50): bool
    {
        return random_int(1, 100) <= $chance;
    }

    public function randomElement(array $items): mixed
    {
        if ($items === []) {
            throw new InvalidArgumentException('Cannot pick from an empty list.');
        }

        return array_values($items)[random_int(0, count($items) - 1)];
    }

    /** Datum između dva izraza za strtotime ("-1 year" ... "now"). */
    public function date(string $format = 'Y-m-d', string $from = '-1 year', string $to = 'now'): string
    {
        $a = strtotime($from);
        $b = strtotime($to);

        if ($a === false || $b === false) {
            throw new InvalidArgumentException('Invalid date range.');
        }

        return date($format, random_int(min($a, $b), max($a, $b)));
    }

    public function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
