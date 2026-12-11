<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use River\Core\Support\Faker;

class FakerTest extends TestCase
{
    public function testNamesAndEmails(): void
    {
        $f = new Faker();

        $this->assertMatchesRegularExpression('/^\S+ \S+$/u', $f->name());
        $this->assertMatchesRegularExpression('/^[a-z0-9.-]+@example\.test$/', $f->email());
    }

    public function testEmailsAreUnique(): void
    {
        $f = new Faker();
        $emails = [];

        for ($i = 0; $i < 200; $i++) {
            $emails[] = $f->email();
        }

        $this->assertCount(200, array_unique($emails));
        $this->assertCount(200, array_unique(array_map(fn() => (new Faker())->email(), range(1, 50)) + $emails), 'ni između instanci');
    }

    public function testText(): void
    {
        $f = new Faker();

        $this->assertCount(4, explode(' ', $f->words(4)));
        $this->assertMatchesRegularExpression('/^[A-Z][a-z ]+\.$/', $f->sentence(5));
        $this->assertGreaterThanOrEqual(2, substr_count($f->paragraph(3), '.'));
    }

    public function testNumbersBooleansAndElements(): void
    {
        $f = new Faker();

        for ($i = 0; $i < 50; $i++) {
            $n = $f->numberBetween(5, 7);
            $this->assertTrue($n >= 5 && $n <= 7);
        }

        $this->assertTrue($f->boolean(100));
        $this->assertFalse($f->boolean(0));
        $this->assertContains($f->randomElement(['a', 'b']), ['a', 'b']);
        $this->assertSame('x', $f->randomElement(['k' => 'x']));
    }

    public function testRandomElementOfEmptyListThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Faker())->randomElement([]);
    }

    public function testDatesStayInsideTheRange(): void
    {
        $f = new Faker();

        for ($i = 0; $i < 30; $i++) {
            $d = $f->date('Y-m-d', '2026-01-01', '2026-01-31');
            $this->assertTrue($d >= '2026-01-01' && $d <= '2026-01-31', $d);
        }

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $f->date());
    }

    public function testInvalidDateRange(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Faker())->date('Y-m-d', 'not a date');
    }

    public function testSlugAndUuid(): void
    {
        $f = new Faker();

        $this->assertSame('hodzic-dzenan', $f->slug('Hodžić Dženan'));
        $this->assertSame('a-b', $f->slug('  A!! B  '));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $f->uuid());
    }
}
