<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\LibraryStatus;
use App\Services\ReleaseSearchPage;
use Illuminate\Http\Request;

/**
 * One page of search results.
 */
class ReleaseSearchResource extends ReleaseListResource
{
    /** @param array<int, LibraryStatus> $library keyed by Discogs id */
    public function __construct(
        private readonly ReleaseSearchPage $page,
        array $library,
    ) {
        parent::__construct($page->releases, $library);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'meta' => [
                'page' => $this->page->page,
                'pages' => $this->page->pages,
                'per_page' => $this->page->perPage,
                'total' => $this->page->total,
            ],
        ];
    }
}
