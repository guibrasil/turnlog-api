<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SearchReleasesRequest;
use App\Http\Resources\ReleaseDetailResource;
use App\Http\Resources\ReleaseResource;
use App\Http\Resources\ReleaseSearchResource;
use App\Models\User;
use App\Services\LibraryStatusService;
use App\Services\ReleaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReleaseController extends Controller
{
    public function __construct(
        private readonly ReleaseService $releases,
        private readonly LibraryStatusService $library,
    ) {}

    public function search(SearchReleasesRequest $request): ReleaseSearchResource
    {
        /** @var User $user */
        $user = $request->user();

        $page = $this->releases->search(
            query: $request->validated('q'),
            page: $request->integer('page', 1),
        );

        return new ReleaseSearchResource($page, $this->library->forReleases($user, $page->releases));
    }

    /** A release saved by this request is still a plain read, so it returns 200 and not 201. */
    public function show(Request $request, int $discogsId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $release = $this->releases->find($discogsId);

        return (new ReleaseDetailResource($release, $this->library->forRelease($user, $release)))
            ->response()
            ->setStatusCode(200);
    }

    public function barcode(Request $request, string $barcode): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $release = $this->releases->findByBarcode($barcode);

        return (new ReleaseResource($release, $this->library->forRelease($user, $release)))
            ->response()
            ->setStatusCode(200);
    }
}
