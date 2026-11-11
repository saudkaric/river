<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Validation\Validator;
use Tests\TestCase;

class DatabaseValidationTest extends TestCase
{
    protected bool $useDatabase = true;

    private function errors(array $data, array $rules): array
    {
        return (new Validator($data, $rules))->errors();
    }

    public function testUnique(): void
    {
        $user = $this->makeUser(['email' => 'taken@test.dev']);

        $this->assertSame(
            ['email' => ['The email has already been taken.']],
            $this->errors(['email' => 'taken@test.dev'], ['email' => 'unique:users,email'])
        );
        $this->assertSame([], $this->errors(['email' => 'free@test.dev'], ['email' => 'unique:users,email']));
        $this->assertSame([], $this->errors(['email' => 'taken@test.dev'], ['email' => "unique:users,email,{$user->id}"]));
    }

    public function testExists(): void
    {
        $this->makeUser(['email' => 'here@test.dev']);

        $this->assertSame([], $this->errors(['email' => 'here@test.dev'], ['email' => 'exists:users,email']));
        $this->assertSame(
            ['email' => ['The selected email is invalid.']],
            $this->errors(['email' => 'gone@test.dev'], ['email' => 'exists:users,email'])
        );
    }
}
