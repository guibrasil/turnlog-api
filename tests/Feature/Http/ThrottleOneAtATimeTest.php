<?php

declare(strict_types=1);

use App\Http\Middleware\ThrottleOneAtATime;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Sleep;

const LIMITED = '/api/v1/testing/limited';

/** Whether another request could count with this limit now. */
function counterIsFree(string $limit): bool
{
    $lock = Cache::lock('throttle:'.md5("testing{$limit}"), 1);

    return $lock->get() && $lock->release();
}

beforeEach(function (): void {
    $this->freeWhileAnswering = null;
    RateLimiter::for('testing', fn (): array => [Limit::perHour(3)->by('hour'), Limit::perMinute(2)->by('minute')]);
    Route::middleware(['api', ThrottleOneAtATime::class.':testing'])->get(LIMITED, function (): JsonResponse {
        $this->freeWhileAnswering = counterIsFree('hour') && counterIsFree('minute');

        return new JsonResponse(['data' => 'ok']);
    });
});

it('counts like the normal limiter', function (): void {
    $this->getJson(LIMITED)->assertOk()->assertHeader('X-RateLimit-Limit', 2)->assertHeader('X-RateLimit-Remaining', 1);
    $this->getJson(LIMITED)->assertOk()->assertHeader('X-RateLimit-Remaining', 0);

    $this->getJson(LIMITED)
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'too_many_requests')
        ->assertHeader('Retry-After');
});

it('locks every counter while counting, but not while answering', function (): void {
    $free = [];
    Event::listen(RetrievingKey::class, function (RetrievingKey $event) use (&$free): void {
        if (in_array($event->key, [md5('testinghour'), md5('testingminute')], strict: true)) {
            array_push($free, counterIsFree('hour'), counterIsFree('minute'));
        }
    });

    $this->getJson(LIMITED)->assertOk();

    expect($free)->not->toBeEmpty()->each->toBeFalse()
        ->and($this->freeWhileAnswering)->toBeTrue();
});

it('frees the counters after refusing a request', function (): void {
    foreach (range(1, 3) as $request) {
        $this->getJson(LIMITED);
    }

    expect(counterIsFree('hour'))->toBeTrue()->and(counterIsFree('minute'))->toBeTrue();
});

it('refuses a request that waits too long for its turn', function (): void {
    Sleep::fake(syncWithCarbon: true);
    Cache::lock('throttle:'.md5('testingminute'), 60)->get();

    $this->getJson(LIMITED)
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'too_many_requests')
        ->assertHeader('Retry-After', 1);

    expect($this->freeWhileAnswering)->toBeNull();
});

it('protects the requests for a code', function (): void {
    $route = collect(Route::getRoutes()->getRoutes())->sole(fn ($route): bool => $route->uri() === 'api/v1/auth/email-codes');

    expect($route->gatherMiddleware())->toContain(ThrottleOneAtATime::class.':email-codes');
});
