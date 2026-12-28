<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class AppleSignInRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'identity_token' => ['required', 'string', 'max:8192'],
            'authorization_code' => ['required', 'string', 'max:2048'],
            'nonce' => ['required', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }
}
