<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Http\FormRequest;

class AvatarRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title'  => 'string|max:50',
            'avatar' => 'required|image|max:100',
        ];
    }
}
