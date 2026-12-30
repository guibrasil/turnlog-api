<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ErrorCode;
use App\Exceptions\Discogs\DiscogsException;
use App\Exceptions\Discogs\DiscogsNotFoundException;
use App\Exceptions\Discogs\DiscogsRateLimitException;
use App\Exceptions\Identity\IdentityException;
use App\Exceptions\Identity\IdentityProviderUnavailableException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Turns every exception into the one error shape the apps know. Exception
 * messages stay in the log, because they can hold internal details.
 */
final class ApiErrorRenderer
{
    /** Returns null when Laravel should render the exception itself. */
    public function render(Throwable $e, Request $request): ?JsonResponse
    {
        if ($e instanceof HttpResponseException || ! ($request->is('api/*') || $request->expectsJson())) {
            return null;
        }

        return match (true) {
            $e instanceof ValidationException => $this->respond(ErrorCode::ValidationFailed, fields: $e->errors()),
            $e instanceof AuthenticationException => $this->respond(ErrorCode::Unauthenticated),
            $e instanceof EmailCodeException,
            $e instanceof IdentityException,
            $e instanceof PictureRefusedException => $this->respond($e->errorCode()),
            // Larger than PHP itself accepts, so it never reached our own limit.
            $e instanceof PostTooLargeException => $this->respond(ErrorCode::FileTooLarge),
            $e instanceof IdentityProviderUnavailableException => $this->respond(ErrorCode::SignInUnavailable),
            $e instanceof DiscogsNotFoundException => $this->respond(ErrorCode::NotFound),
            $e instanceof DiscogsRateLimitException => $this->respond(
                ErrorCode::DiscogsUnavailable,
                headers: ['Retry-After' => (string) $e->retryAfter()],
            ),
            $e instanceof DiscogsException => $this->respond(ErrorCode::DiscogsUnavailable),
            $e instanceof HttpExceptionInterface => $this->respond(
                ErrorCode::fromStatus($e->getStatusCode()),
                status: $e->getStatusCode(),
                headers: $e->getHeaders(),
            ),
            default => $this->respond(ErrorCode::ServerError),
        };
    }

    /**
     * @param  array<string, array<int, string>>  $fields
     * @param  array<string, mixed>  $headers
     */
    private function respond(
        ErrorCode $code,
        ?int $status = null,
        array $fields = [],
        array $headers = [],
    ): JsonResponse {
        return new JsonResponse(
            data: ['error' => [
                'code' => $code->value,
                'message' => $code->message(),
                'fields' => (object) $fields,
            ]],
            status: $status ?? $code->status(),
            headers: $headers,
        );
    }
}
