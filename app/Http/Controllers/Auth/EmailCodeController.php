<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RequestEmailCodeRequest;
use App\Http\Requests\Auth\VerifyEmailCodeRequest;
use App\Http\Resources\EmailCodeResource;
use App\Http\Resources\SessionResource;
use App\Services\EmailCodeService;
use Illuminate\Http\JsonResponse;

class EmailCodeController extends Controller
{
    public function __construct(private readonly EmailCodeService $emailCodes) {}

    public function store(RequestEmailCodeRequest $request): JsonResponse
    {
        $this->emailCodes->send($request->validated('email'));

        return (new EmailCodeResource)->response()->setStatusCode(202);
    }

    public function verify(VerifyEmailCodeRequest $request): SessionResource
    {
        return new SessionResource($this->emailCodes->signIn(
            email: $request->validated('email'),
            code: $request->validated('code'),
            deviceName: $request->validated('device_name'),
        ));
    }
}
