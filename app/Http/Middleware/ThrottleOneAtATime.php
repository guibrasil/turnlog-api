<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Http\Response as EmptyResponse;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel's limiter reads a counter and then adds to it, so requests that arrive
 * together can all pass. Here each request counts alone, and is answered after
 * the counters are free again.
 */
class ThrottleOneAtATime extends ThrottleRequests
{
    private const int LOCK_SECONDS = 10;

    private const int WAIT_SECONDS = 5;

    private const int RETRY_MILLISECONDS = 50;

    /**
     * @param  Request  $request
     * @param  array<int, object>  $limits
     */
    protected function handleRequest($request, Closure $next, array $limits): Response
    {
        // Always in the same order, so two requests can't wait for each other.
        $keys = collect($limits)->pluck('key')->sort()->values()->all();

        try {
            $counted = $this->whileLocked(
                $keys,
                fn (): Response => parent::handleRequest($request, fn (): Response => new EmptyResponse, $limits),
            );
        } catch (LockTimeoutException) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => 1]);
        }

        $response = $next($request);

        foreach (['X-RateLimit-Limit', 'X-RateLimit-Remaining'] as $header) {
            $response->headers->set($header, $counted->headers->get($header));
        }

        return $response;
    }

    /** @param array<int, string> $keys */
    private function whileLocked(array $keys, Closure $action): Response
    {
        if ($keys === []) {
            return $action();
        }

        return Cache::lock('throttle:'.array_shift($keys), self::LOCK_SECONDS)
            ->betweenBlockedAttemptsSleepFor(self::RETRY_MILLISECONDS)
            ->block(self::WAIT_SECONDS, fn (): Response => $this->whileLocked($keys, $action));
    }
}
