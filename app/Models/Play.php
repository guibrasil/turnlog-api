<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time that a record was played. It is deleted with its record.
 *
 * The app makes a new `idempotency_key` for each play, and sends the same one when
 * it tries again. It is saved in lowercase, because SQLite and MariaDB don't agree on
 * whether capitals are different.
 */
#[Fillable(['collection_item_id', 'idempotency_key', 'played_at'])]
class Play extends Model
{
    /** @use HasFactory<PlayFactory> */
    use HasFactory;

    public $timestamps = false;

    public function collectionItem(): BelongsTo
    {
        return $this->belongsTo(CollectionItem::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'played_at' => 'datetime',
        ];
    }
}
