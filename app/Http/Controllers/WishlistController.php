<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AddToWishlistRequest;
use App\Http\Requests\ListLibraryRequest;
use App\Http\Resources\LibraryItemResource;
use App\Http\Resources\LibraryPageResource;
use App\Models\User;
use App\Services\LibraryMoveService;
use App\Services\WishlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WishlistController extends Controller
{
    public function __construct(
        private readonly WishlistService $wishlistService,
        private readonly LibraryMoveService $moveService,
    ) {}

    public function index(ListLibraryRequest $request): LibraryPageResource
    {
        /** @var User $user */
        $user = $request->user();

        $page = $this->wishlistService->getItems(
            user: $user,
            sort: $request->sort(),
            order: $request->order(),
            search: $request->validated('q'),
            page: $request->integer('page', 1),
        );

        return new LibraryPageResource($page, $request->sort());
    }

    public function store(AddToWishlistRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $discogsId = $request->filled('discogs_id') ? $request->integer('discogs_id') : null;

        $item = $request->filled('collection_item_id')
            ? $this->moveService->toWishlist($user, $request->integer('collection_item_id'), $discogsId)
            : $this->wishlistService->addRelease($user, $discogsId);

        return (new LibraryItemResource($item))
            ->response()
            ->setStatusCode($item->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $item): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->wishlistService->removeItem($user, $item);

        return response()->noContent();
    }
}
