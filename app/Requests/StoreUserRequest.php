<?php

declare(strict_types=1);

namespace App\Requests;

use River\Core\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'name'  => 'required|string|min:2|max:100',
            'email' => 'required|email|max:150|unique:users,email',
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'This email is already registered.',
        ];
    }
}
