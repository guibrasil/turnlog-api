<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

class ProfileService
{
    public function rename(User $user, string $name): User
    {
        $user->update(['name' => $name]);

        return $user;
    }

    /** Counts each list on its own, so that it also works when the account has just been deleted. */
    public function withCounts(User $user): User
    {
        return $user->forceFill([
            'collection_items_count' => $user->collectionItems()->count(),
            'wishlist_items_count' => $user->wishlistItems()->count(),
        ])->syncOriginal();
    }
}
