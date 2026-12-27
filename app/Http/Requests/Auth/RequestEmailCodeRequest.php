<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\EmailAddress;

class RequestEmailCodeRequest extends EmailCodeRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'email' => EmailAddress::RULES,
        ];
    }
}
