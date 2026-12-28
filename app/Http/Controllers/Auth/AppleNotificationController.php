<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AppleNotificationRequest;
use App\Services\AppleNotificationService;
use Illuminate\Http\Response;

class AppleNotificationController extends Controller
{
    public function __construct(private readonly AppleNotificationService $notifications) {}

    public function store(AppleNotificationRequest $request): Response
    {
        $this->notifications->receive($request->validated('payload'));

        return response()->noContent(Response::HTTP_OK);
    }
}
