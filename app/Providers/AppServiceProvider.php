<?php

declare(strict_types=1);

namespace App\Providers;

use App\Discogs\CachingDiscogsClient;
use App\Discogs\DiscogsClient;
use App\Discogs\HttpDiscogsClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DiscogsClient::class, fn (): CachingDiscogsClient => new CachingDiscogsClient(
            new HttpDiscogsClient(token: config('services.discogs.token')),
        ));
    }

    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip())
        );

        RateLimiter::for('auth', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip())
        );
    }
}
