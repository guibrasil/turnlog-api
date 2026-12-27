<?php

declare(strict_types=1);

namespace App\Services;

use App\Discogs\DiscogsClient;
use App\Enums\LibrarySort;
use App\Enums\SortOrder;
use App\Exceptions\DuplicateWishlistItemException;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use Illuminate\Pagination\LengthAwarePaginator;

class WishlistService
{
    public function __construct(
        private readonly DiscogsClient $discogs,
        private readonly ReleaseImporter $importer,
        private readonly LibraryQuery $library,
    ) {}

    public function getItems(
        User $user,
        LibrarySort $sort = LibrarySort::AddedAt,
        ?SortOrder $order = null,
        ?string $search = null,
        int $page = 1,
    ): LengthAwarePaginator {
        $wishlist = Wishlist::firstOrCreate(
            ['user_id' => $user->id],
            ['name' => 'My Wishlist'],
        );

        return $this->library->paginate($wishlist->items(), $sort, $order, $search, $page);
    }

    public function addRelease(User $user, int $discogsId): WishlistItem
    {
        $wishlist = Wishlist::firstOrCreate(
            ['user_id' => $user->id],
            ['name' => 'My Wishlist'],
        );

        $release = Release::where('discogs_id', $discogsId)->first()
            ?? $this->importer->import($this->discogs->getRelease($discogsId));

        if ($wishlist->items()->where('release_id', $release->id)->exists()) {
            throw new DuplicateWishlistItemException(
                "Release {$discogsId} is already in your wishlist.",
            );
        }

        return $wishlist->items()->create(['release_id' => $release->id]);
    }

    public function removeItem(User $user, int $itemId): void
    {
        WishlistItem::whereHas(
            'wishlist',
            fn ($q) => $q->where('user_id', $user->id),
        )->findOrFail($itemId)->delete();
    }

    /**
     * @param  int[]  $discogsIds
     * @return int[]
     */
    public function wishlistedDiscogsIds(User $user, array $discogsIds): array
    {
        if (empty($discogsIds)) {
            return [];
        }

        return WishlistItem::query()
            ->join('wishlists', 'wishlists.id', '=', 'wishlist_items.wishlist_id')
            ->join('releases', 'releases.id', '=', 'wishlist_items.release_id')
            ->where('wishlists.user_id', $user->id)
            ->whereIn('releases.discogs_id', $discogsIds)
            ->pluck('releases.discogs_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function hasRelease(User $user, int $discogsId): bool
    {
        return in_array($discogsId, $this->wishlistedDiscogsIds($user, [$discogsId]), strict: true);
    }
}
