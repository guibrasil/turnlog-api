<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Release;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds what a collector already has of the releases on a page.
 */
class LibraryStatusService
{
    public function forRelease(User $user, Release $release): LibraryStatus
    {
        return $this->forReleases($user, collect([$release]))[$release->discogs_id];
    }

    /**
     * @param  Collection<int, Release>  $releases
     * @return array<int, LibraryStatus> keyed by Discogs id
     */
    public function forReleases(User $user, Collection $releases): array
    {
        if ($releases->isEmpty()) {
            return [];
        }

        $items = $this->items($user, $releases);
        $collected = $items->where('list', 'collection');
        $collectedIds = $collected->pluck('item_id', 'discogs_id');
        $wishlistedIds = $items->where('list', 'wishlist')->pluck('item_id', 'discogs_id');
        $pressings = $collected->whereNotNull('master_id')->groupBy('master_id');

        return $releases->mapWithKeys(fn (Release $release): array => [
            $release->discogs_id => new LibraryStatus(
                collectionItemId: $collectedIds->get($release->discogs_id),
                wishlistItemId: $wishlistedIds->get($release->discogs_id),
                ownsOtherPressing: $release->master_id !== null
                    && $pressings->get($release->master_id, collect())
                        ->contains(fn (object $item): bool => $item->discogs_id !== $release->discogs_id),
            ),
        ])->all();
    }

    /**
     * Reads both lists in one query, so a page costs the same as one album.
     *
     * @param  Collection<int, Release>  $releases
     * @return Collection<int, object{list: string, item_id: int, discogs_id: int, master_id: ?int}>
     */
    private function items(User $user, Collection $releases): Collection
    {
        $discogsIds = $releases->pluck('discogs_id');
        $masterIds = $releases->pluck('master_id')->filter()->unique();

        $wishlist = $this->list('wishlist', 'wishlists', 'wishlist_items', $user)
            ->whereIn('releases.discogs_id', $discogsIds);

        return $this->list('collection', 'collections', 'collection_items', $user)
            ->where(fn (Builder $query): Builder => $query
                ->whereIn('releases.discogs_id', $discogsIds)
                ->orWhereIn('releases.master_id', $masterIds))
            ->unionAll($wishlist)
            ->get()
            ->map(fn (object $item): object => (object) [
                'list' => $item->list_name,
                'item_id' => (int) $item->item_id,
                'discogs_id' => (int) $item->discogs_id,
                'master_id' => $item->master_id === null ? null : (int) $item->master_id,
            ]);
    }

    private function list(string $name, string $lists, string $items, User $user): Builder
    {
        return DB::table($items)
            ->join($lists, "{$lists}.id", '=', "{$items}.{$name}_id")
            ->join('releases', 'releases.id', '=', "{$items}.release_id")
            ->where("{$lists}.user_id", $user->id)
            ->select(["{$items}.id as item_id", 'releases.discogs_id', 'releases.master_id'])
            ->selectRaw('? as list_name', [$name]);
    }
}
