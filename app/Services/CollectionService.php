<?php

declare(strict_types=1);

namespace App\Services;

use App\Discogs\DiscogsClient;
use App\Exceptions\DuplicateCollectionItemException;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CollectionService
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

        $collection = Collection::firstOrCreate(
            ['user_id' => $user->id],
            ['name' => 'My Collection'],
        );

        $query = $collection->items()
            ->select('collection_items.*')
            ->join('releases', 'releases.id', '=', 'collection_items.release_id');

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
            default => 'collection_items.created_at',
        };

        return $query
            ->with('release')
            ->orderBy($column, $order)
            ->paginate(perPage: 20, page: $page);
    }

    public function addRelease(User $user, int $discogsId, ?int $wishlistItemId = null): CollectionItem
    {
        return DB::transaction(function () use ($user, $discogsId, $wishlistItemId): CollectionItem {
            $collection = Collection::firstOrCreate(
                ['user_id' => $user->id],
                ['name' => 'My Collection'],
            );

            $release = Release::where('discogs_id', $discogsId)->first()
                ?? $this->importer->import($this->discogs->getRelease($discogsId));

            if ($collection->items()->where('release_id', $release->id)->exists()) {
                throw new DuplicateCollectionItemException(
                    "Release {$discogsId} is already in your collection.",
                );
            }

            $item = $collection->items()->create(['release_id' => $release->id]);

            if ($wishlistItemId !== null) {
                WishlistItem::whereHas(
                    'wishlist',
                    fn ($q) => $q->where('user_id', $user->id),
                )->findOrFail($wishlistItemId)->delete();
            }

            return $item;
        });
    }

    public function removeItem(User $user, int $itemId): void
    {
        CollectionItem::whereHas(
            'collection',
            fn ($q) => $q->where('user_id', $user->id),
        )->findOrFail($itemId)->delete();
    }

    /**
     * @param  int[]  $discogsIds
     * @return int[]
     */
    public function ownedDiscogsIds(User $user, array $discogsIds): array
    {
        if (empty($discogsIds)) {
            return [];
        }

        return CollectionItem::query()
            ->join('collections', 'collections.id', '=', 'collection_items.collection_id')
            ->join('releases', 'releases.id', '=', 'collection_items.release_id')
            ->where('collections.user_id', $user->id)
            ->whereIn('releases.discogs_id', $discogsIds)
            ->pluck('releases.discogs_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function hasRelease(User $user, int $discogsId): bool
    {
        return in_array($discogsId, $this->ownedDiscogsIds($user, [$discogsId]), strict: true);
    }
}
