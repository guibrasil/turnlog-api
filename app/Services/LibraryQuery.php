<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LibrarySort;
use App\Enums\SortOrder;
use App\Support\SortKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Searches, sorts and pages the items of a collection or a wishlist.
 */
class LibraryQuery
{
    private const int PER_PAGE = 50;

    public function paginate(
        HasMany $items,
        LibrarySort $sort,
        ?SortOrder $order = null,
        ?string $search = null,
        int $page = 1,
    ): LengthAwarePaginator {
        $table = $items->getRelated()->getTable();
        $query = $items->getQuery()
            ->select("{$table}.*")
            ->join('releases', 'releases.id', '=', "{$table}.release_id")
            ->with('release');

        if ($search !== null) {
            $this->search($query, $search);
        }

        $this->sort($query, $table, $sort, ($order ?? $sort->defaultOrder())->value);

        return $query->paginate(perPage: self::PER_PAGE, page: $page);
    }

    /**
     * The ids of all the items, in order, for reading a long list in parts.
     *
     * @return list<int>
     */
    public function ids(HasMany $items, LibrarySort $sort): array
    {
        $table = $items->getRelated()->getTable();
        $query = $items->getQuery()->join('releases', 'releases.id', '=', "{$table}.release_id");

        $this->sort($query, $table, $sort, $sort->defaultOrder()->value);

        return $query->pluck("{$table}.id")->all();
    }

    /** Every word must be in the artist or in the title, in any order. */
    private function search(Builder $query, string $search): void
    {
        foreach ($this->words($search) as $word) {
            $query->where(fn (Builder $query): Builder => $this->matchWord($query, $word));
        }
    }

    /**
     * The sort columns have no accents, but they leave out an artist's article
     * and names without Latin letters, so the original columns count too.
     */
    private function matchWord(Builder $query, string $word): Builder
    {
        $pattern = $this->pattern($word);
        $query
            ->whereRaw("LOWER(releases.artist) LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("LOWER(releases.title) LIKE ? ESCAPE '!'", [$pattern]);

        if ($this->hasPlainForm($word)) {
            $plainPattern = $this->pattern(SortKey::forTitle($word));
            $query
                ->orWhereRaw("releases.sort_artist LIKE ? ESCAPE '!'", [$plainPattern])
                ->orWhereRaw("releases.sort_title LIKE ? ESCAPE '!'", [$plainPattern]);
        }

        return $query;
    }

    /**
     * A sort key drops the characters it can't write in Latin letters, so
     * searching for what is left of "アルバム1" would find every "1".
     */
    private function hasPlainForm(string $word): bool
    {
        $withoutAccentMarks = (string) preg_replace('/\p{M}+/u', '', $word);

        return $withoutAccentMarks !== '' && array_all(
            mb_str_split($withoutAccentMarks),
            fn (string $character): bool => SortKey::forTitle($character) !== '',
        );
    }

    /**
     * Databases disagree on how to write a backslash in a query, so `!` is the
     * escape character. Every query with this pattern needs `ESCAPE '!'`.
     */
    private function pattern(string $word): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';
    }

    /** @return array<int, string> */
    private function words(string $search): array
    {
        $words = preg_split('/\s+/u', mb_strtolower(mb_scrub($search)), flags: PREG_SPLIT_NO_EMPTY);

        return array_unique($words ?: []);
    }

    /** Every sort ends with the id, so that a record never moves between pages. */
    private function sort(Builder $query, string $table, LibrarySort $sort, string $order): void
    {
        match ($sort) {
            LibrarySort::AddedAt => $query
                ->orderBy("{$table}.created_at", $order)
                ->orderBy("{$table}.id", $order),
            LibrarySort::Artist => $query
                ->orderByRaw($this->withoutLetterLast('releases.sort_artist'))
                ->orderBy('releases.sort_artist', $order)
                ->orderBy('releases.sort_title')
                ->orderBy("{$table}.id"),
            LibrarySort::Title => $query
                ->orderByRaw($this->withoutLetterLast('releases.sort_title'))
                ->orderBy('releases.sort_title', $order)
                ->orderBy('releases.sort_artist')
                ->orderBy("{$table}.id"),
            LibrarySort::Year => $query
                ->orderByRaw('CASE WHEN releases.year IS NULL THEN 1 ELSE 0 END')
                ->orderBy('releases.year', $order)
                ->orderBy('releases.sort_title')
                ->orderBy("{$table}.id"),
        };
    }

    private function withoutLetterLast(string $column): string
    {
        return "CASE WHEN SUBSTR({$column}, 1, 1) BETWEEN 'a' AND 'z' THEN 0 ELSE 1 END";
    }
}
