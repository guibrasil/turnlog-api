<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SearchReleasesRequest;
use App\Http\Resources\CachedReleaseResource;
use App\Http\Resources\ReleaseCollection;
use App\Http\Resources\ReleaseDetailResource;
use App\Models\User;
use App\Services\CollectionService;
use App\Services\ReleaseService;
use App\Services\WishlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReleaseController extends Controller
{
    public function __construct(
        private readonly ReleaseService $releaseService,
        private readonly CollectionService $collectionService,
        private readonly WishlistService $wishlistService,
    ) {}

    public function search(SearchReleasesRequest $request): ReleaseCollection
    {
        /** @var User $user */
        $user = $request->user();

        $response = $this->releaseService->search(
            query: $request->validated('q'),
            page: $request->integer('page', 1),
        );

        $resultIds = collect($response['results'] ?? [])
            ->map(fn (array $r) => (int) $r['id'])
            ->all();

        return new ReleaseCollection(
            $response,
            collectedIds: $this->collectionService->ownedDiscogsIds($user, $resultIds),
            wishlistedIds: $this->wishlistService->wishlistedDiscogsIds($user, $resultIds),
        );
    }

    public function show(Request $request, int $discogsId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $release = $this->releaseService->find($discogsId);

        return (new ReleaseDetailResource(
            $release,
            inCollection: $this->collectionService->hasRelease($user, $discogsId),
            inWishlist: $this->wishlistService->hasRelease($user, $discogsId),
        ))->response()->setStatusCode(200);
    }

    public function barcode(Request $request, string $barcode): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $release = $this->releaseService->findByBarcode($barcode);

        return (new CachedReleaseResource(
            $release,
            inCollection: $this->collectionService->hasRelease($user, $release->discogs_id),
            inWishlist: $this->wishlistService->hasRelease($user, $release->discogs_id),
        ))->response()->setStatusCode(200);
    }
}
