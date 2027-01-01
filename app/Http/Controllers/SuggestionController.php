<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SuggestionsRequest;
use App\Http\Resources\SuggestionsResource;
use App\Models\User;
use App\Services\SuggestionService;

class SuggestionController extends Controller
{
    public function __invoke(SuggestionsRequest $request, SuggestionService $suggestionService): SuggestionsResource
    {
        /** @var User $user */
        $user = $request->user();

        return new SuggestionsResource(
            $suggestionService->suggest($user, $request->moment(), $request->excludedItemIds()),
        );
    }
}
