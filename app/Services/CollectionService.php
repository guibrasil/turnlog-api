<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LibrarySort;
use App\Enums\SortOrder;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CollectionService
{
    public function __construct(
        private readonly ReleaseService $releases,
        private readonly LibraryQuery $library,
        private readonly WishlistService $wishlists,
    ) {}

    public function collectionOf(User $user): Collection
    {
        return Collection::firstOrCreate(
            ['user_id' => $user->id],
            ['name' => 'My Collection'],
        );
    }

    public function getItems(
        User $user,
        LibrarySort $sort = LibrarySort::AddedAt,
        ?SortOrder $order = null,
        ?string $search = null,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->library->paginate($this->collectionOf($user)->items(), $sort, $order, $search, $page);
    }

    /**
     * Also takes the album off the wishlist. Returns the existing item when the
     * album is already in the collection.
     *
     * The wishlist item is locked first, for the reason given in LibraryMoveService.
     */
    public function addRelease(User $user, int $discogsId): CollectionItem
    {
        $release = $this->releases->find($discogsId);
        $collection = $this->collectionOf($user);
        $wishlist = $this->wishlists->wishlistOf($user);

        return DB::transaction(function () use ($release, $collection, $wishlist): CollectionItem {
            /** @var ?WishlistItem $wishlistItem */
            $wishlistItem = $wishlist->items()->where('release_id', $release->id)->lockForUpdate()->first();

            return $wishlistItem === null
                ? $collection->items()->createOrFirst(['release_id' => $release->id])
                : $this->takeFromWishlist($collection, $wishlistItem);
        });
    }

    /**
     * Remembers the wishlist date, so that an undo can restore it, and whether a move
     * created the collection item, so that an undo knows if it can delete it. An
     * ordinary add is not a move. Call this in a transaction that has locked the
     * wishlist item.
     */
    public function takeFromWishlist(
        Collection $collection,
        WishlistItem $wishlistItem,
        bool $isMove = false,
    ): CollectionItem {
        $item = $collection->items()->createOrFirst(['release_id' => $wishlistItem->release_id]);
        $item->update([
            'wishlisted_at' => $wishlistItem->created_at,
            'created_by_move' => $isMove && $item->wasRecentlyCreated,
        ]);
        $wishlistItem->delete();

        return $item;
    }

    public function removeItem(User $user, int $itemId): void
    {
        CollectionItem::whereHas(
            'collection',
            fn ($q) => $q->where('user_id', $user->id),
        )->findOrFail($itemId)->delete();
    }
}
