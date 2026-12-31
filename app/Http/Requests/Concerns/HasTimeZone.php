<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Support\TimeZoneName;
use DateTimeZone;

/**
 * For a request whose only field is `time_zone`, so that dates are those of
 * where the collector is. The default is UTC.
 */
trait HasTimeZone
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
