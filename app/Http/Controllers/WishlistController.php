<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AddToWishlistRequest;
use App\Http\Requests\ListLibraryRequest;
use App\Http\Resources\LibraryItemResource;
use App\Http\Resources\LibraryPageResource;
use App\Models\User;
use App\Services\WishlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WishlistController extends Controller
{
    public function __construct(private readonly WishlistService $wishlistService) {}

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

        $item = $this->wishlistService->addRelease(
            user: $user,
            discogsId: $request->integer('discogs_id'),
        );

        return (new LibraryItemResource($item))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, int $item): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->wishlistService->removeItem($user, $item);

        return response()->noContent();
    }
}
