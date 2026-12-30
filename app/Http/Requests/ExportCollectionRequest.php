<?php

declare(strict_types=1);

namespace App\Http\Requests;

use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;

class ExportCollectionRequest extends FormRequest
{
    /**
     * Phones can still send the older names of some time zones.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'time_zone' => ['sometimes', 'timezone:all_with_bc'],
        ];
    }

    public function timeZone(): DateTimeZone
    {
        return new DateTimeZone($this->validated('time_zone', 'UTC'));
    }
}
