<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class SavePlayRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
        ];
    }

    /** In lowercase, because iPhones write a UUID in capitals. */
    public function idempotencyKey(): string
    {
        return Str::lower($this->validated('idempotency_key'));
    }
}
