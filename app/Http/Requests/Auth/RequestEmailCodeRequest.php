<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;

class RequestEmailCodeRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'email' => EmailAddress::RULES,
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => EmailAddress::normalize($this->input('email'))]);
        }
    }
}
