<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LibrarySort;
use App\Enums\SortOrder;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Pagination\LengthAwarePaginator;

class WishlistService
{
    public function __construct(
        private readonly ReleaseService $releases,
        private readonly LibraryQuery $library,
    ) {}

    public function wishlistOf(User $user): Wishlist
    {
        return Wishlist::firstOrCreate(
            ['user_id' => $user->id],
            ['name' => 'My Wishlist'],
        );
    }

    public function getItems(
        User $user,
        LibrarySort $sort = LibrarySort::AddedAt,
        ?SortOrder $order = null,
        ?string $search = null,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->library->paginate($this->wishlistOf($user)->items(), $sort, $order, $search, $page);
    }

    /** Returns the existing item when the album is already in the wishlist. */
    public function addRelease(User $user, int $discogsId): WishlistItem
    {
        $release = $this->releases->find($discogsId);

        return $this->wishlistOf($user)->items()->createOrFirst(['release_id' => $release->id]);
    }

    public function removeItem(User $user, int $itemId): void
    {
        WishlistItem::whereHas(
            'wishlist',
            fn ($q) => $q->where('user_id', $user->id),
        )->findOrFail($itemId)->delete();
    }
}
