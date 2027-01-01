<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Collection;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;

/**
 * Makes requests that change the same collection wait for each other.
 */
class CollectionChanges
{
    private const int ATTEMPTS_AFTER_DEADLOCK = 3;

    /**
     * Saves everything the change does, or nothing.
     *
     * Every change locks the collection before anything else. Without that, two that
     * use the same records in a different order, such as a move and its undo, could
     * each hold what the other needs, and the database would stop one of them.
     *
     * Nothing may be read before the lock either, because some databases would then
     * hide what the request before this one has just saved.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     *
     * @throws AuthenticationException when the account has just been deleted
     */
    public function oneAtATime(Collection $collection, Closure $change): mixed
    {
        return DB::transaction(function () use ($collection, $change): mixed {
            if (Collection::whereKey($collection->id)->lockForUpdate()->value('id') === null) {
                throw new AuthenticationException;
            }

            return $change();
        }, self::ATTEMPTS_AFTER_DEADLOCK);
    }
}
