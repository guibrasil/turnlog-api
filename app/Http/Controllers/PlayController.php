<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SavePlayRequest;
use App\Http\Resources\PlayResource;
use App\Models\User;
use App\Services\PlayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PlayController extends Controller
{
    public function __construct(private readonly PlayService $playService) {}

    public function store(SavePlayRequest $request, int $item): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $play = $this->playService->save($user, $item, $request->idempotencyKey());

        return (new PlayResource($play))
            ->response()
            ->setStatusCode($play->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $item, int $play): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->playService->remove($user, $item, $play);

        return response()->noContent();
    }
}
