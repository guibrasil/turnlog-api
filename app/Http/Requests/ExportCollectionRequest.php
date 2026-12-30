<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\TimeZoneName;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;

class ExportCollectionRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'time_zone' => ['sometimes', 'timezone'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('time_zone'))) {
            $this->merge(['time_zone' => TimeZoneName::current($this->input('time_zone'))]);
        }
    }

    public function timeZone(): DateTimeZone
    {
        return new DateTimeZone($this->validated('time_zone', 'UTC'));
    }
}
