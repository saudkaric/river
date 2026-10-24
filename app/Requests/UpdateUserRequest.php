<?php

declare(strict_types=1);

namespace App\Requests;

use River\Core\Http\FormRequest;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        $id = $this->route('user'); // sirova vrijednost iz URL-a: /admin/users/{user}

        return [
            'name'  => 'required|string|min:2|max:100',
            'email' => "required|email|max:150|unique:users,email,{$id}",
        ];
    }
}
