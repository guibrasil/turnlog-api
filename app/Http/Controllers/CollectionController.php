<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AddToCollectionRequest;
use App\Http\Requests\ListLibraryRequest;
use App\Http\Resources\LibraryItemResource;
use App\Http\Resources\LibraryPageResource;
use App\Models\User;
use App\Services\CollectionService;
use App\Services\LibraryMoveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CollectionController extends Controller
{
    public function __construct(
        private readonly CollectionService $collectionService,
        private readonly LibraryMoveService $moveService,
    ) {}

    public function index(ListLibraryRequest $request): LibraryPageResource
    {
        /** @var User $user */
        $user = $request->user();

        $page = $this->collectionService->getItems(
            user: $user,
            sort: $request->sort(),
            order: $request->order(),
            search: $request->validated('q'),
            page: $request->integer('page', 1),
        );

        return new LibraryPageResource($page, $request->sort());
    }

    public function store(AddToCollectionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $discogsId = $request->integer('discogs_id');

        $item = $request->filled('wishlist_item_id')
            ? $this->moveService->toCollection($user, $request->integer('wishlist_item_id'), $discogsId)
            : $this->collectionService->addRelease($user, $discogsId);

        return (new LibraryItemResource($item))
            ->response()
            ->setStatusCode($item->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $item): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->collectionService->removeItem($user, $item);

        return response()->noContent();
    }
}
