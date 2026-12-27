<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\CollectionStatsResource;
use App\Http\Resources\ProfileResource;
use App\Models\User;
use App\Services\CollectionStatsService;
use App\Services\ProfileService;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $profileService,
        private readonly CollectionStatsService $collectionStats,
    ) {}

    public function show(Request $request): ProfileResource
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadCount(['collectionItems', 'wishlistItems']);

        return new ProfileResource($user);
    }

    public function update(UpdateProfileRequest $request): ProfileResource
    {
        /** @var User $user */
        $user = $request->user();

        $updated = $this->profileService->rename($user, $request->validated('name'));
        $updated->loadCount(['collectionItems', 'wishlistItems']);

        return new ProfileResource($updated);
    }

    public function stats(Request $request): CollectionStatsResource
    {
        /** @var User $user */
        $user = $request->user();

        return new CollectionStatsResource($this->collectionStats->forUser($user));
    }
}
