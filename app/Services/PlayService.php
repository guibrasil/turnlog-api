<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CollectionItem;
use App\Models\Play;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class PlayService
{
    public function __construct(private readonly CollectionService $collections) {}

    /**
     * Saves that a record is being played now. Returns the existing play when the
     * key was already used for this record, so the apps can safely try again.
     *
     * Locking the record makes a repeated request wait, and stops the record from
     * being removed just as its play is saved. It comes first, because some
     * databases would hide the play that a simultaneous request has just saved, if
     * anything was read before it.
     *
     * @throws ModelNotFoundException
     */
    public function save(User $user, int $itemId, string $idempotencyKey): Play
    {
        $collection = $this->collections->collectionOf($user);

        return DB::transaction(function () use ($collection, $itemId, $idempotencyKey): Play {
            /** @var CollectionItem $item */
            $item = $collection->items()->lockForUpdate()->findOrFail($itemId);

            return $item->plays()->createOrFirst(
                ['idempotency_key' => $idempotencyKey],
                ['played_at' => now()],
            )->setRelation('collectionItem', $item->load('release'));
        });
    }

    /** @throws ModelNotFoundException also when the play is on another record */
    public function remove(User $user, int $itemId, int $playId): void
    {
        $this->collections->collectionOf($user)
            ->items()->findOrFail($itemId)
            ->plays()->findOrFail($playId)
            ->delete();
    }
}
