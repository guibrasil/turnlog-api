<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RequestEmailCodeRequest;
use App\Http\Resources\EmailCodeResource;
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
}
