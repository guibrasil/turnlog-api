<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\CollectionSuggestions;
use App\Services\SuggestionCandidate;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property CollectionSuggestions $resource
 */
class SuggestionsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'suggestions' => array_map(fn (SuggestionCandidate $suggestion): array => [
                'item' => new LibraryItemResource($suggestion->item),
                'reasons' => array_map($this->reason(...), $suggestion->reasons()),
            ], $this->resource->suggestions),
            'has_more' => $this->resource->hasMore,
        ];
    }

    /**
     * @param  array<string, mixed>  $reason
     * @return array<string, mixed>
     */
    private function reason(array $reason): array
    {
        return array_map(
            fn (mixed $value): mixed => $value instanceof CarbonInterface ? $value->toIso8601ZuluString() : $value,
            $reason,
        );
    }
}
