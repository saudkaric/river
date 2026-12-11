<?php

declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use River\Core\Console\Scheduling\CronExpression;

class CronExpressionTest extends TestCase
{
    private function due(string $expression, string $at): bool
    {
        return (new CronExpression($expression))->isDue(new DateTimeImmutable($at));
    }

    private function next(string $expression, string $after): ?string
    {
        return (new CronExpression($expression))->nextRun(new DateTimeImmutable($after))?->format('Y-m-d H:i');
    }

    public function testEveryMinuteIsAlwaysDue(): void
    {
        $this->assertTrue($this->due('* * * * *', '2026-12-11 13:47:30'));
    }

    public function testExactMinuteAndHour(): void
    {
        $this->assertTrue($this->due('30 8 * * *', '2026-12-11 08:30:59'));
        $this->assertFalse($this->due('30 8 * * *', '2026-12-11 08:31'));
        $this->assertFalse($this->due('30 8 * * *', '2026-12-11 09:30'));
    }

    public function testStepsListsAndRanges(): void
    {
        $this->assertTrue($this->due('*/15 * * * *', '2026-12-11 10:45'));
        $this->assertFalse($this->due('*/15 * * * *', '2026-12-11 10:50'));
        $this->assertTrue($this->due('0,30 * * * *', '2026-12-11 10:30'));
        $this->assertTrue($this->due('0 9-17 * * *', '2026-12-11 17:00'));
        $this->assertFalse($this->due('0 9-17 * * *', '2026-12-11 18:00'));
        $this->assertTrue($this->due('0-20/10 * * * *', '2026-12-11 10:20'));
        $this->assertFalse($this->due('0-20/10 * * * *', '2026-12-11 10:25'));
        $this->assertTrue($this->due('5/20 * * * *', '2026-12-11 10:45'), '5,25,45');
    }

    public function testDayOfWeek(): void
    {
        // 2026-12-11 je petak
        $this->assertTrue($this->due('0 0 * * 5', '2026-12-11 00:00'));
        $this->assertFalse($this->due('0 0 * * 1', '2026-12-11 00:00'));
        $this->assertTrue($this->due('0 0 * * 1-5', '2026-12-11 00:00'));
        $this->assertTrue($this->due('0 0 * * 0', '2026-12-13 00:00'), 'nedjelja = 0');
        $this->assertTrue($this->due('0 0 * * 7', '2026-12-13 00:00'), 'nedjelja = 7');
    }

    public function testDayOfMonthAndMonth(): void
    {
        $this->assertTrue($this->due('0 0 1 * *', '2026-12-01 00:00'));
        $this->assertFalse($this->due('0 0 1 * *', '2026-12-02 00:00'));
        $this->assertTrue($this->due('0 0 25 12 *', '2026-12-25 00:00'));
        $this->assertFalse($this->due('0 0 25 12 *', '2026-11-25 00:00'));
    }

    public function testDayOfMonthAndDayOfWeekAreOrWhenBothRestricted(): void
    {
        // "15. u mjesecu ILI petak" (klasični cron)
        $this->assertTrue($this->due('0 0 15 * 5', '2026-12-11 00:00'), 'petak');
        $this->assertTrue($this->due('0 0 15 * 5', '2026-12-15 00:00'), '15.');
        $this->assertFalse($this->due('0 0 15 * 5', '2026-12-14 00:00'));
    }

    public function testNextRunWithinTheDay(): void
    {
        $this->assertSame('2026-12-11 08:30', $this->next('30 8 * * *', '2026-12-11 07:00'));
        $this->assertSame('2026-12-12 08:30', $this->next('30 8 * * *', '2026-12-11 08:30'), 'strogo poslije');
        $this->assertSame('2026-12-11 10:15', $this->next('*/15 * * * *', '2026-12-11 10:10:40'));
    }

    public function testNextRunJumpsOverDaysMonthsAndYears(): void
    {
        $this->assertSame('2026-12-14 08:00', $this->next('0 8 * * 1', '2026-12-11 12:00'), 'sljedeći ponedjeljak');
        $this->assertSame('2027-01-01 00:00', $this->next('0 0 1 * *', '2026-12-11 12:00'));
        $this->assertSame('2027-03-15 06:00', $this->next('0 6 15 3 *', '2026-12-11 12:00'));
    }

    public function testNextRunWhenNoDateEverMatches(): void
    {
        $this->assertNull($this->next('0 0 31 2 *', '2026-12-11 12:00'));
    }

    public function testInvalidExpressionsAreRejected(): void
    {
        foreach (['* * * *', '* * * * * *', '60 * * * *', '* 24 * * *', '* * 0 * *', '* * * 13 *', '* * * * 8', 'a * * * *', '*/0 * * * *', '5-1 * * * *', '1- * * * *', ''] as $bad) {
            try {
                new CronExpression($bad);
                $this->fail("Expected [$bad] to be rejected.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testExpressionIsKeptAsGiven(): void
    {
        $this->assertSame('0 8 * * 1-5', (new CronExpression('0 8 * * 1-5'))->expression());
    }
}
