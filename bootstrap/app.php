<?php

declare(strict_types=1);

use App\Exceptions\ApiErrorRenderer;
use App\Exceptions\DeletedAccountMapper;
use App\Exceptions\EmailCodeException;
use App\Exceptions\Identity\IdentityException;
use App\Exceptions\PictureRefusedException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // There is no login page, so a guest gets a 401 instead of a redirect.
        $middleware->redirectGuestsTo(null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A mistyped code, a refused token or a refused picture is not a fault.
        $exceptions->dontReport([
            EmailCodeException::class,
            IdentityException::class,
            PictureRefusedException::class,
        ]);

        $exceptions->map((new DeletedAccountMapper)->map(...));

        $exceptions->render(
            fn (Throwable $e, Request $request): ?JsonResponse => (new ApiErrorRenderer)->render($e, $request),
        );
    })->create();
