<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CollectionItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['collection_id', 'release_id', 'wishlisted_at', 'created_by_move'])]
class CollectionItem extends Model
{
    /** @use HasFactory<CollectionItemFactory> */
    use HasFactory;

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }

    public function plays(): HasMany
    {
        return $this->hasMany(Play::class);
    }

    /** Reads what LibraryItemResource shows, without the full Discogs reply, which is large. */
    #[Scope]
    protected function withAlbum(Builder $query): void
    {
        $query->with('release:id,discogs_id,master_id,title,artist,year,cover_url,label,catalog_number,country,format,genres,styles');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'wishlisted_at' => 'datetime',
            'created_by_move' => 'boolean',
        ];
    }
}
