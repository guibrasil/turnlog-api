<?php

declare(strict_types=1);

namespace App\Providers;

use App\Discogs\CachingDiscogsClient;
use App\Discogs\DiscogsClient;
use App\Discogs\HttpDiscogsClient;
use App\Identity\AppleIdentityProvider;
use App\Identity\GoogleIdentityProvider;
use App\Identity\HttpAppleIdentityProvider;
use App\Identity\HttpGoogleIdentityProvider;
use App\Models\EmailCode;
use App\Services\SessionService;
use App\Support\EmailAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DiscogsClient::class, fn (): CachingDiscogsClient => new CachingDiscogsClient(
            new HttpDiscogsClient(token: config('services.discogs.token')),
        ));

        $this->app->singleton(AppleIdentityProvider::class, fn (): HttpAppleIdentityProvider => new HttpAppleIdentityProvider(
            clientId: config('services.apple.client_id'),
            teamId: config('services.apple.team_id'),
            keyId: config('services.apple.key_id'),
            privateKey: config('services.apple.private_key'),
        ));

        $this->app->singleton(GoogleIdentityProvider::class, fn (): HttpGoogleIdentityProvider => new HttpGoogleIdentityProvider(
            clientIds: config('services.google.client_ids'),
        ));
    }

    public function boot(): void
    {
        Sanctum::authenticateAccessTokensUsing(
            fn (PersonalAccessToken $token, bool $isValid): bool => $isValid && app(SessionService::class)->isInUse($token),
        );

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip())
        );

        RateLimiter::for('collection-export', fn (Request $request): Limit => Limit::perMinute(5)->by($request->user()?->id ?: $request->ip())
        );

        // The longest limit comes first, because Retry-After uses the first one reached.
        RateLimiter::for('profile-picture', fn (Request $request): array => [
            Limit::perDay(30)->by("day:{$request->user()->id}"),
            Limit::perMinute(5)->by("minute:{$request->user()->id}"),
        ]);

        RateLimiter::for('auth', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip())
        );

        RateLimiter::for('apple-notifications', fn (Request $request): Limit => Limit::perMinute(300)->by($request->ip())
        );

        RateLimiter::for('email-codes', fn (Request $request): array => $this->emailCodeLimits($request));
    }

    /**
     * The longest limits come first, because Retry-After uses the first one reached.
     *
     * @return array<int, Limit>
     */
    private function emailCodeLimits(Request $request): array
    {
        $limits = [
            Limit::perHour(30)->by("ip-hour:{$request->ip()}"),
            Limit::perMinute(10)->by("ip-minute:{$request->ip()}"),
        ];

        if (! is_string($request->input('email'))) {
            return $limits;
        }

        $email = EmailAddress::normalize($request->input('email'));

        return [
            Limit::perDay(10)->by("email-day:{$email}"),
            Limit::perHour(5)->by("email-hour:{$email}"),
            Limit::perSecond(1, EmailCode::RESEND_SECONDS)->by("email-resend:{$email}"),
            ...$limits,
        ];
    }
}
