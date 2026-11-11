<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use River\Core\Validation\ValidationException;
use River\Core\Validation\Validator;

class ValidatorTest extends TestCase
{
    private function errors(array $data, array $rules, array $messages = []): array
    {
        return (new Validator($data, $rules, $messages))->errors();
    }

    public function testRequiredFailsForMissingNullAndBlank(): void
    {
        foreach ([[], ['name' => null], ['name' => ''], ['name' => '   ']] as $data) {
            $this->assertSame(
                ['name' => ['The name field is required.']],
                $this->errors($data, ['name' => 'required'])
            );
        }
    }

    public function testValidDataHasNoErrors(): void
    {
        $this->assertSame([], $this->errors(['name' => 'Saud'], ['name' => 'required|string|min:2']));
    }

    public function testEmptyOptionalFieldSkipsOtherRules(): void
    {
        $this->assertSame([], $this->errors(['nickname' => ''], ['nickname' => 'nullable|min:3']));
    }

    public function testStringLengthRules(): void
    {
        $rules = ['name' => 'string|min:3|max:5'];

        $this->assertSame('The name must be at least 3 characters.', $this->errors(['name' => 'ab'], $rules)['name'][0]);
        $this->assertSame('The name must not be longer than 5 characters.', $this->errors(['name' => 'abcdef'], $rules)['name'][0]);
        $this->assertSame([], $this->errors(['name' => 'abcd'], $rules));
    }

    public function testNumericSizeRules(): void
    {
        $rules = ['age' => 'integer|min:18|max:65'];

        $this->assertSame('The age must be at least 18.', $this->errors(['age' => '17'], $rules)['age'][0]);
        $this->assertSame('The age must not be greater than 65.', $this->errors(['age' => '70'], $rules)['age'][0]);
        $this->assertSame('The age must be an integer.', $this->errors(['age' => 'abc'], $rules)['age'][0]);
        $this->assertSame([], $this->errors(['age' => '30'], $rules));
    }

    #[DataProvider('emails')]
    public function testEmailRule(string $email, bool $valid): void
    {
        $this->assertSame($valid, $this->errors(['email' => $email], ['email' => 'email']) === []);
    }

    public static function emails(): array
    {
        return [
            ['user@example.com', true],
            ['a.b+c@sub.example.org', true],
            ['not-an-email', false],
            ['a@', false],
            ['@example.com', false],
        ];
    }

    #[DataProvider('booleans')]
    public function testBooleanRule(mixed $value, bool $valid): void
    {
        $this->assertSame($valid, $this->errors(['flag' => $value], ['flag' => 'boolean']) === []);
    }

    public static function booleans(): array
    {
        return [[true, true], [false, true], [0, true], [1, true], ['0', true], ['1', true], ['yes', false], [2, false]];
    }

    public function testConfirmed(): void
    {
        $rules = ['password' => 'required|confirmed'];

        $this->assertSame([], $this->errors(['password' => 'secret123', 'password_confirmation' => 'secret123'], $rules));
        $this->assertSame(
            ['password' => ['The password confirmation does not match.']],
            $this->errors(['password' => 'secret123', 'password_confirmation' => 'other'], $rules)
        );
    }

    public function testInRule(): void
    {
        $this->assertSame([], $this->errors(['role' => 'admin'], ['role' => 'in:admin,editor']));
        $this->assertSame(
            ['role' => ['The selected role is invalid.']],
            $this->errors(['role' => 'viewer'], ['role' => 'in:admin,editor'])
        );
    }

    public function testRegexRuleWithArraySyntax(): void
    {
        $rules = ['code' => ['required', 'regex:/^(a|b)\d$/']];

        $this->assertSame([], $this->errors(['code' => 'a1'], $rules));
        $this->assertSame(['code' => ['The code format is invalid.']], $this->errors(['code' => 'c1'], $rules));
    }

    public function testCustomMessages(): void
    {
        $errors = $this->errors([], ['name' => 'required'], ['name.required' => 'Please tell us your name.']);

        $this->assertSame(['name' => ['Please tell us your name.']], $errors);
    }

    public function testValidateReturnsOnlyFieldsWithRules(): void
    {
        $validated = (new Validator(['name' => 'Saud', 'extra' => 'x'], ['name' => 'required|string']))->validate();

        $this->assertSame(['name' => 'Saud'], $validated);
    }

    public function testValidateThrowsWithErrors(): void
    {
        try {
            (new Validator([], ['name' => 'required']))->validate();
            $this->fail('ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertSame(['name' => ['The name field is required.']], $e->errors());
        }
    }

    public function testUnknownRuleThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->errors(['name' => 'x'], ['name' => 'nonsense']);
    }
}
