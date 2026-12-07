<?php

declare(strict_types=1);

namespace App\Services;

use App\Discogs\DiscogsClient;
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
    ) {}

    public function getItems(
        User $user,
        int $page = 1,
        string $sort = 'added_at',
        ?string $order = null,
        ?string $q = null,
    ): LengthAwarePaginator {
        $order ??= $sort === 'added_at' ? 'desc' : 'asc';

        $wishlist = Wishlist::firstOrCreate(
            ['user_id' => $user->id],
            ['name' => 'My Wishlist'],
        );

        $query = $wishlist->items()
            ->select('wishlist_items.*')
            ->join('releases', 'releases.id', '=', 'wishlist_items.release_id');

        if ($q !== null && $q !== '') {
            $search = '%'.strtolower($q).'%';
            $query->where(function ($inner) use ($search): void {
                $inner->whereRaw('LOWER(releases.artist) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(releases.title) LIKE ?', [$search]);
            });
        }

        $column = match ($sort) {
            'artist' => 'releases.artist',
            'title' => 'releases.title',
            'year' => 'releases.year',
            default => 'wishlist_items.created_at',
        };

        return $query
            ->with('release')
            ->orderBy($column, $order)
            ->paginate(perPage: 20, page: $page);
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
