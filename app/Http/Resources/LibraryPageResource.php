<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\LibrarySort;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * One page of the collection or the wishlist.
 */
class LibraryPageResource extends ResourceCollection
{
    public function __construct(
        LengthAwarePaginator $page,
        private readonly LibrarySort $sort,
    ) {
        parent::__construct($page);
    }

    /** @return array<int, LibraryItemResource> */
    public function toArray(Request $request): array
    {
        return $this->collection
            ->map(fn (mixed $item): LibraryItemResource => new LibraryItemResource($item, $this->sort))
            ->all();
    }

    /**
     * Replaces Laravel's links and meta with the same meta that a search returns.
     *
     * @param  array<string, mixed>  $paginated
     * @param  array<string, mixed>  $default
     * @return array{meta: array<string, int>}
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return [
            'meta' => [
                'page' => $paginated['current_page'],
                'pages' => $paginated['last_page'],
                'per_page' => $paginated['per_page'],
                'total' => $paginated['total'],
            ],
        ];
    }
}
