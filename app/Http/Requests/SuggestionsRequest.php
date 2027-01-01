<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Mood;
use App\Enums\Season;
use App\Enums\Weather;
use App\Services\SuggestionMoment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SuggestionsRequest extends FormRequest
{
    private const int MAX_EXCLUDED = 1000;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'mood' => ['nullable', Rule::enum(Mood::class)],
            'weather' => ['nullable', Rule::enum(Weather::class)],
            'season' => ['nullable', Rule::enum(Season::class)],
            'local_date' => ['nullable', 'date_format:Y-m-d'],
            'local_time' => ['nullable', 'date_format:H:i'],
            'exclude_item_ids' => ['nullable', 'list', 'max:'.self::MAX_EXCLUDED],
            'exclude_item_ids.*' => ['required', 'integer', 'min:1'],
        ];
    }

    public function moment(): SuggestionMoment
    {
        return new SuggestionMoment(
            mood: $this->enum('mood', Mood::class),
            weather: $this->enum('weather', Weather::class),
            season: $this->enum('season', Season::class),
            localDate: $this->validated('local_date'),
            localTime: $this->validated('local_time'),
        );
    }

    /** @return list<int> */
    public function excludedItemIds(): array
    {
        return array_map(intval(...), $this->validated('exclude_item_ids') ?? []);
    }
}
