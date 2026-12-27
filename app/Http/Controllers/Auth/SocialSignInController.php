<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\GoogleSignInRequest;
use App\Http\Resources\SessionResource;
use App\Services\SocialSignInService;

class SocialSignInController extends Controller
{
    public function __construct(private readonly SocialSignInService $signIn) {}

    public function google(GoogleSignInRequest $request): SessionResource
    {
        return new SessionResource($this->signIn->signInWithGoogle(
            idToken: $request->validated('id_token'),
            deviceName: $request->validated('device_name'),
        ));
    }
}
