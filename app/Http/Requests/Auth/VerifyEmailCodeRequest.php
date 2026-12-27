<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\EmailAddress;

class VerifyEmailCodeRequest extends EmailCodeRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'email' => EmailAddress::RULES,
            'code' => ['bail', 'required', 'string', 'digits:6'],
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }
}
