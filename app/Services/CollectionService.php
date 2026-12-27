<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LibrarySort;
use App\Enums\SortOrder;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class CollectionService
{
    public function __construct(
        private readonly ReleaseService $releases,
        private readonly LibraryQuery $library,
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

    /** Returns the existing item when the album is already in the collection. */
    public function addRelease(User $user, int $discogsId): CollectionItem
    {
        $release = $this->releases->find($discogsId);

        return $this->collectionOf($user)->items()->createOrFirst(['release_id' => $release->id]);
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
