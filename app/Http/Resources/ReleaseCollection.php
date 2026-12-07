<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class ReleaseCollection extends ResourceCollection
{
    public $collects = ReleaseResource::class;

    /** @var array<string, mixed> */
    private array $pagination = [];

    /** @var int[] */
    private array $collectedIds;

    /** @var int[] */
    private array $wishlistedIds;

    /**
     * @param  array<string, mixed>  $discogsResponse
     * @param  int[]  $collectedIds
     * @param  int[]  $wishlistedIds
     */
    public function __construct(
        array $discogsResponse,
        array $collectedIds = [],
        array $wishlistedIds = [],
    ) {
        parent::__construct(collect($discogsResponse['results'] ?? []));
        $this->pagination = $discogsResponse['pagination'] ?? [];
        $this->collectedIds = $collectedIds;
        $this->wishlistedIds = $wishlistedIds;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'data' => $this->collection->map(function (mixed $item) use ($request): array {
                $discogsId = (int) ($item['id'] ?? 0);

                return (new ReleaseResource(
                    $item,
                    inCollection: in_array($discogsId, $this->collectedIds, strict: true),
                    inWishlist: in_array($discogsId, $this->wishlistedIds, strict: true),
                ))->toArray($request);
            })->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function with(Request $request): array
    {
        return [
            'meta' => [
                'page' => $this->pagination['page'] ?? 1,
                'pages' => $this->pagination['pages'] ?? 1,
                'per_page' => $this->pagination['per_page'] ?? 50,
                'total' => $this->pagination['items'] ?? 0,
            ],
        ];
    }
}
