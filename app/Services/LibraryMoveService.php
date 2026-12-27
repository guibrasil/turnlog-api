<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves albums between a collector's two lists. A repeated move returns the
 * item that the first one created, so the apps can safely try again.
 *
 * Each transaction starts by locking the item it moves. Reading anything before
 * that would let MySQL hide what a simultaneous move has just saved.
 */
class LibraryMoveService
{
    public function __construct(
        private readonly CollectionService $collections,
        private readonly WishlistService $wishlists,
    ) {}

    /**
     * Remembers the wishlist date, so that toWishlist() can restore it.
     *
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function toCollection(User $user, int $wishlistItemId, int $discogsId): CollectionItem
    {
        $collection = $this->collections->collectionOf($user);
        $wishlist = $this->wishlists->wishlistOf($user);
        $releaseId = $this->releaseId($discogsId);

        return DB::transaction(function () use ($collection, $wishlist, $wishlistItemId, $releaseId): CollectionItem {
            /** @var ?WishlistItem $wishlistItem */
            $wishlistItem = $wishlist->items()->lockForUpdate()->find($wishlistItemId);

            if ($wishlistItem === null) {
                return $collection->items()->where('release_id', $releaseId)->firstOrFail();
            }

            $this->ensureSameAlbum('wishlist_item_id', $wishlistItem->release_id, $releaseId);

            $item = $collection->items()->createOrFirst(['release_id' => $wishlistItem->release_id]);
            $item->update(['wishlisted_at' => $wishlistItem->created_at]);
            $wishlistItem->delete();

            return $item;
        });
    }

    /**
     * Undoes toCollection().
     *
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function toWishlist(User $user, int $collectionItemId, ?int $discogsId = null): WishlistItem
    {
        $collection = $this->collections->collectionOf($user);
        $wishlist = $this->wishlists->wishlistOf($user);
        $releaseId = $discogsId === null ? null : $this->releaseId($discogsId);

        return DB::transaction(function () use (
            $collection,
            $wishlist,
            $collectionItemId,
            $discogsId,
            $releaseId,
        ): WishlistItem {
            /** @var ?CollectionItem $collectionItem */
            $collectionItem = $collection->items()->lockForUpdate()->find($collectionItemId);

            if ($collectionItem === null) {
                return $wishlist->items()->where('release_id', $releaseId)->firstOrFail();
            }

            if ($discogsId !== null) {
                $this->ensureSameAlbum('collection_item_id', $collectionItem->release_id, $releaseId);
            }

            $item = $wishlist->items()->createOrFirst(
                ['release_id' => $collectionItem->release_id],
                ['created_at' => $collectionItem->wishlisted_at ?? now()],
            );
            $collectionItem->delete();

            return $item;
        });
    }

    /** An album in either list is always saved, so there is no need to ask Discogs. */
    private function releaseId(int $discogsId): ?int
    {
        return Release::where('discogs_id', $discogsId)->value('id');
    }

    private function ensureSameAlbum(string $field, int $itemReleaseId, ?int $releaseId): void
    {
        if ($itemReleaseId !== $releaseId) {
            throw ValidationException::withMessages([$field => 'This item is a different album.']);
        }
    }
}
