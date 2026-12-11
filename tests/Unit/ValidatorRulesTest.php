<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Validation\Validator;

class ValidatorRulesTest extends TestCase
{
    private function errors(array $data, array $rules, array $messages = []): array
    {
        return (new Validator($data, $rules, $messages))->errors();
    }

    private function passes(array $data, array $rules): bool
    {
        return $this->errors($data, $rules) === [];
    }

    public function testArray(): void
    {
        $this->assertTrue($this->passes(['tags' => ['a']], ['tags' => 'array']));
        $this->assertFalse($this->passes(['tags' => 'a'], ['tags' => 'array']));
        $this->assertSame(['tags' => ['The tags must be a list.']], $this->errors(['tags' => 'a'], ['tags' => 'array']));
    }

    public function testArraySizeRules(): void
    {
        $this->assertTrue($this->passes(['t' => [1, 2]], ['t' => 'array|min:1|max:2']));
        $this->assertFalse($this->passes(['t' => [1, 2, 3]], ['t' => 'array|max:2']));
        $this->assertTrue($this->passes(['t' => [1, 2]], ['t' => 'array|between:1,3']));
        $this->assertTrue($this->passes(['t' => [1, 2]], ['t' => 'array|size:2']));
    }

    public function testBetweenForStringsAndNumbers(): void
    {
        $this->assertTrue($this->passes(['name' => 'abc'], ['name' => 'between:2,4']));
        $this->assertFalse($this->passes(['name' => 'abcde'], ['name' => 'between:2,4']));
        $this->assertTrue($this->passes(['age' => '18'], ['age' => 'integer|between:18,65']));
        $this->assertFalse($this->passes(['age' => '17'], ['age' => 'integer|between:18,65']));
    }

    public function testBetweenMessages(): void
    {
        $this->assertSame(['age' => ['The age must be between 18 and 65.']], $this->errors(['age' => '5'], ['age' => 'integer|between:18,65']));
        $this->assertSame(['name' => ['The name must be between 2 and 4 characters.']], $this->errors(['name' => 'abcdef'], ['name' => 'between:2,4']));
    }

    public function testSize(): void
    {
        $this->assertTrue($this->passes(['code' => 'ABCD'], ['code' => 'size:4']));
        $this->assertFalse($this->passes(['code' => 'ABC'], ['code' => 'size:4']));
        $this->assertTrue($this->passes(['n' => '5'], ['n' => 'integer|size:5']));
    }

    public function testDigits(): void
    {
        $this->assertTrue($this->passes(['pin' => '1234'], ['pin' => 'digits:4']));
        $this->assertFalse($this->passes(['pin' => '123'], ['pin' => 'digits:4']));
        $this->assertFalse($this->passes(['pin' => '12a4'], ['pin' => 'digits:4']));
    }

    public function testAlphaRules(): void
    {
        $this->assertTrue($this->passes(['n' => 'Šaćir'], ['n' => 'alpha']));
        $this->assertFalse($this->passes(['n' => 'Saud1'], ['n' => 'alpha']));
        $this->assertTrue($this->passes(['n' => 'Saud1'], ['n' => 'alpha_num']));
        $this->assertFalse($this->passes(['n' => 'Saud 1'], ['n' => 'alpha_num']));
        $this->assertTrue($this->passes(['n' => 'my_slug-2'], ['n' => 'alpha_dash']));
        $this->assertFalse($this->passes(['n' => 'my slug'], ['n' => 'alpha_dash']));
    }

    public function testDateFormatIsStrict(): void
    {
        $this->assertTrue($this->passes(['d' => '2026-12-09'], ['d' => 'date_format:Y-m-d']));
        $this->assertFalse($this->passes(['d' => '2026-02-31'], ['d' => 'date_format:Y-m-d']));
        $this->assertFalse($this->passes(['d' => '09.12.2026'], ['d' => 'date_format:Y-m-d']));
        $this->assertTrue($this->passes(['t' => '14:30'], ['t' => 'date_format:H:i']));
        $this->assertFalse($this->passes(['t' => '25:30'], ['t' => 'date_format:H:i']));
        $this->assertSame(['d' => ['The d does not match the format Y-m-d.']], $this->errors(['d' => 'x'], ['d' => 'date_format:Y-m-d']));
    }

    public function testAfterAndBeforeWithLiteralDates(): void
    {
        $this->assertTrue($this->passes(['d' => '2026-12-10'], ['d' => 'after:2026-12-09']));
        $this->assertFalse($this->passes(['d' => '2026-12-09'], ['d' => 'after:2026-12-09']));
        $this->assertTrue($this->passes(['d' => '2026-12-09'], ['d' => 'after_or_equal:2026-12-09']));
        $this->assertTrue($this->passes(['d' => '2026-12-08'], ['d' => 'before:2026-12-09']));
        $this->assertFalse($this->passes(['d' => '2026-12-09'], ['d' => 'before:2026-12-09']));
        $this->assertTrue($this->passes(['d' => '2026-12-09'], ['d' => 'before_or_equal:2026-12-09']));
    }

    public function testAfterAcceptsRelativeDatesAndOtherFields(): void
    {
        $this->assertTrue($this->passes(['d' => date('Y-m-d', strtotime('+2 days'))], ['d' => 'after:today']));
        $this->assertFalse($this->passes(['d' => date('Y-m-d', strtotime('-2 days'))], ['d' => 'after:today']));

        $data = ['start' => '2026-01-01', 'end' => '2026-01-05'];
        $this->assertTrue($this->passes($data, ['end' => 'after:start']));
        $this->assertFalse($this->passes(['start' => '2026-01-09', 'end' => '2026-01-05'], ['end' => 'after:start']));
        $this->assertSame(['end' => ['The end must be a date after start.']], $this->errors(['start' => '2026-01-09', 'end' => '2026-01-05'], ['end' => 'after:start']));
    }

    public function testGarbageDatesFailDateComparisons(): void
    {
        $this->assertFalse($this->passes(['d' => 'nope'], ['d' => 'after:2026-01-01']));
        $this->assertFalse($this->passes(['d' => '2026-01-01'], ['d' => 'after:nope']));
    }

    public function testNotInAndDifferent(): void
    {
        $this->assertTrue($this->passes(['role' => 'user'], ['role' => 'not_in:admin,root']));
        $this->assertFalse($this->passes(['role' => 'root'], ['role' => 'not_in:admin,root']));
        $this->assertTrue($this->passes(['a' => 'x', 'b' => 'y'], ['b' => 'different:a']));
        $this->assertFalse($this->passes(['a' => 'x', 'b' => 'x'], ['b' => 'different:a']));
    }

    public function testAccepted(): void
    {
        foreach ([true, '1', 1, 'on', 'yes', 'true'] as $ok) {
            $this->assertTrue($this->passes(['tos' => $ok], ['tos' => 'accepted']), var_export($ok, true));
        }

        foreach (['0', 'no', false] as $bad) {
            $this->assertFalse($this->passes(['tos' => $bad], ['tos' => 'accepted']), var_export($bad, true));
        }

        $this->assertFalse($this->passes([], ['tos' => 'accepted']), 'nečekirana kućica ne šalje polje');
        $this->assertSame(['tos' => ['The tos must be accepted.']], $this->errors([], ['tos' => 'accepted']));
    }

    public function testStartsWithEndsWithAndIp(): void
    {
        $this->assertTrue($this->passes(['u' => 'https://a.b'], ['u' => 'starts_with:http://,https://']));
        $this->assertFalse($this->passes(['u' => 'ftp://a.b'], ['u' => 'starts_with:http://,https://']));
        $this->assertTrue($this->passes(['f' => 'a.png'], ['f' => 'ends_with:.png,.jpg']));
        $this->assertFalse($this->passes(['f' => 'a.gif'], ['f' => 'ends_with:.png,.jpg']));
        $this->assertTrue($this->passes(['ip' => '10.0.0.1'], ['ip' => 'ip']));
        $this->assertTrue($this->passes(['ip' => '::1'], ['ip' => 'ip']));
        $this->assertFalse($this->passes(['ip' => '999.1.1.1'], ['ip' => 'ip']));
    }

    public function testNewRulesSkipEmptyOptionalFields(): void
    {
        $this->assertTrue($this->passes(['d' => ''], ['d' => 'nullable|date_format:Y-m-d|after:today']));
        $this->assertTrue($this->passes([], ['tags' => 'array|min:1']));
    }

    public function testCustomMessagesStillOverrideNewRules(): void
    {
        $errors = $this->errors(['pin' => '1'], ['pin' => 'digits:4'], ['pin.digits' => 'PIN must be 4 digits!']);

        $this->assertSame(['pin' => ['PIN must be 4 digits!']], $errors);
    }

    public function testUnknownRuleStillThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->errors(['a' => 'x'], ['a' => 'fancy_rule']);
    }
}
