<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SessionService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function __construct(private readonly SessionService $sessions) {}

    public function logout(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->sessions->end($user);

        return response()->noContent();
    }
}
