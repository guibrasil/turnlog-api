<?php

declare(strict_types=1);

use App\Enums\SocialProvider;
use App\Models\CollectionItem;
use App\Models\EmailCode;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\ProfilePictureStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\ApiRequest;
use Tests\Support\FakeAppleIdentityProvider;
use Tests\Support\RequestResult;
use Tests\Support\SimultaneousRequests;
use Tests\Support\TestPicture;

/** Saves an account that signs in with Apple, by default, and returns a token of it. */
function savedAccount(bool $usesApple = true): string
{
    $user = User::factory()->create(['email' => FakeAppleIdentityProvider::EMAIL]);
    test()->userId = $user->id;
    test()->owned = CollectionItem::factory()->for($user->collection()->create())->create();
    test()->wished = WishlistItem::factory()->for($user->wishlist()->create())->create();

    if ($usesApple) {
        // From before any notification of these tests.
        $user->socialAccounts()->create([
            'provider' => SocialProvider::Apple, 'provider_user_id' => FakeAppleIdentityProvider::USER_ID, 'refresh_token' => 'refresh-0',
        ])->forceFill(['updated_at' => now()->subHour()])->saveQuietly(['timestamps' => false]);
    }

    return $user->createToken('iPhone')->plainTextToken;
}

function accountRequest(string $action, ?string $token = null): ApiRequest
{
    $email = FakeAppleIdentityProvider::EMAIL;

    return match ($action) {
        'send a code' => ApiRequest::json('POST', 'auth/email-codes', ['email' => $email]),
        'sign in with the code' => ApiRequest::json('POST', 'auth/email-codes/verify', ['email' => $email, 'code' => '012345', 'device_name' => 'iPhone']),
        'sign in with Apple' => ApiRequest::json('POST', 'auth/apple', [
            'identity_token' => 'token', 'authorization_code' => 'code', 'nonce' => 'nonce', 'name' => 'Alex', 'device_name' => 'iPhone',
        ]),
        'Apple says it stopped' => ApiRequest::json('POST', 'auth/apple/notifications', ['payload' => 'consent-revoked']),
        'Apple says it was deleted' => ApiRequest::json('POST', 'auth/apple/notifications', ['payload' => 'account-deleted']),
        'delete the account' => ApiRequest::json('DELETE', 'profile', token: $token),
        'send a picture' => ApiRequest::picture(TestPicture::jpeg(), (string) $token),
        'remove the picture' => ApiRequest::json('DELETE', 'profile/picture', token: $token),
        'rename' => ApiRequest::json('PATCH', 'profile', ['name' => 'Sam'], $token),
        'add a record' => ApiRequest::json('POST', 'collection/items', ['discogs_id' => test()->wished->release->discogs_id], $token),
        'add a wish' => ApiRequest::json('POST', 'wishlist/items', ['discogs_id' => test()->owned->release->discogs_id], $token),
        'undo a move' => ApiRequest::json('POST', 'wishlist/items', ['collection_item_id' => test()->owned->id], $token),
        'remove a record' => ApiRequest::json('DELETE', 'collection/items/'.test()->owned->id, token: $token),
        'play a record' => ApiRequest::json('POST', 'collection/items/'.test()->owned->id.'/plays', ['idempotency_key' => '6f9619ff-8b86-4d01-b42d-00c04fc964ff'], $token),
        'see the highlights' => ApiRequest::json('GET', 'collection/highlights?time_zone=UTC', token: $token),
        'use the app' => ApiRequest::json('GET', 'profile', token: $token),
    };
}

/** Every token, linked account and picture belongs to an account that exists. */
function expectNothingLeftBehind(): void
{
    expect(PersonalAccessToken::whereNotIn('tokenable_id', User::pluck('id'))->count())->toBe(0)
        ->and(SocialAccount::count())->toBeLessThanOrEqual(1)
        ->and(User::count())->toBeLessThanOrEqual(1);

    $files = Storage::disk(ProfilePictureStore::DISK)->allFiles();
    $expected = User::whereNotNull('picture_version')->get()
        ->map(fn (User $user): string => "{$user->id}/{$user->picture_version}.jpg")->all();
    expect($files)->toBe($expected);
}

beforeEach(function (): void {
    $this->clearPictures = fn (): bool => Storage::disk(ProfilePictureStore::DISK)->deleteDirectory('');
});

it('saves one code when two are sent', function (): void {
    SimultaneousRequests::inEveryOrder(
        fn (): array => [accountRequest('send a code'), accountRequest('send a code')],
        function (RequestResult $one, RequestResult $other): void {
            expectAnswer($one, [202, 204, 200]);
            expectAnswer($other, [202, 204, 200]);
            expect(EmailCode::count())->toBe(1);
        },
    );
});

it('accepts a code once', function (): void {
    SimultaneousRequests::inEveryOrder(
        function (): array {
            saveCode(FakeAppleIdentityProvider::EMAIL);

            return [accountRequest('sign in with the code'), accountRequest('sign in with the code')];
        },
        function (RequestResult $one, RequestResult $other): void {
            expectAnswer($one, [200, 422]);
            expectAnswer($other, [200, 422]);
            expect($one->status)->not->toBe($other->status)
                ->and(User::count())->toBe(1)
                ->and(PersonalAccessToken::count())->toBe(1);
        },
    );
});

it('creates one account for two first sign-ins', function (string $one, string $other): void {
    SimultaneousRequests::inEveryOrder(
        function () use ($one, $other): array {
            saveCode(FakeAppleIdentityProvider::EMAIL);

            return [accountRequest($one), accountRequest($other)];
        },
        function (RequestResult $first, RequestResult $second): void {
            expectAnswer($first, [200]);
            expectAnswer($second, [200]);
            expect($first->body['data']['user']['id'])->toBe($second->body['data']['user']['id'])
                ->and(User::count())->toBe(1)
                ->and(SocialAccount::count())->toBe(1);
        },
    );
})->with([
    'twice with Apple' => ['sign in with Apple', 'sign in with Apple'],
    'with Apple and a code' => ['sign in with Apple', 'sign in with the code'],
]);

it('leaves nothing behind when an account is deleted', function (string $action, string $other): void {
    SimultaneousRequests::inEveryOrder(
        function () use ($action, $other): array {
            ($this->clearPictures)();
            saveCode(FakeAppleIdentityProvider::EMAIL);
            $token = savedAccount();

            return [accountRequest($action, $token), accountRequest($other, $token)];
        },
        function (RequestResult $one, RequestResult $deletion) use ($action, $other): void {
            // The account, its code or its record was deleted first.
            expectAnswer($one, [200, 201, 204, 401, 404, 422]);
            expectAnswer($deletion, [200, 204, 401]);
            expectNothingLeftBehind();

            if (! str_starts_with($action, 'sign in') && $other === 'delete the account') {
                expect(User::find(test()->userId))->toBeNull();
            }
        },
    );
})->with([
    'sign in with the code', 'sign in with Apple', 'send a picture', 'remove the picture', 'rename', 'delete the account',
    'use the app', 'add a record', 'add a wish', 'undo a move', 'remove a record', 'play a record', 'see the highlights',
])->with(['delete the account', 'Apple says it was deleted']);

it('agrees with Apple while someone signs in', function (string $notification): void {
    SimultaneousRequests::inEveryOrder(
        function () use ($notification): array {
            savedAccount();

            return [accountRequest('sign in with Apple'), accountRequest($notification)];
        },
        function (RequestResult $signIn, RequestResult $notification): void {
            expectAnswer($signIn, [200]);
            expectAnswer($notification, [200]);
            expectNothingLeftBehind();
        },
    );
})->with(['Apple says it stopped', 'Apple says it was deleted']);

it('handles the same notification of Apple twice', function (string $notification): void {
    SimultaneousRequests::inEveryOrder(
        function () use ($notification): array {
            savedAccount();

            return [accountRequest($notification), accountRequest($notification)];
        },
        function (RequestResult $one, RequestResult $other): void {
            expectAnswer($one, [200]);
            expectAnswer($other, [200]);
            expect(PersonalAccessToken::count())->toBe(0);
            expectNothingLeftBehind();
        },
    );
})->with(['Apple says it stopped', 'Apple says it was deleted']);

it('keeps one picture of several', function (string $other): void {
    SimultaneousRequests::inEveryOrder(
        function () use ($other): array {
            ($this->clearPictures)();
            $token = savedAccount();

            return [accountRequest('send a picture', $token), accountRequest($other, $token)];
        },
        function (RequestResult $one, RequestResult $second): void {
            expectAnswer($one, [200]);
            expectAnswer($second, [200]);
            expectNothingLeftBehind();
        },
    );
})->with(['send a picture', 'remove the picture', 'rename']);

it('deletes old tokens without stopping anyone', function (string $action): void {
    SimultaneousRequests::inEveryOrder(
        function () use ($action): array {
            saveCode(FakeAppleIdentityProvider::EMAIL);
            $token = savedAccount();
            $other = User::factory()->create();
            $other->createToken('old phone')->accessToken->forceFill(['created_at' => now()->subDays(181)])->save();
            $otherToken = $other->createToken('iPhone')->plainTextToken;

            return [accountRequest('sign in with the code', $token), accountRequest($action, $otherToken)];
        },
        function (RequestResult $signIn, RequestResult $other): void {
            expectAnswer($signIn, [200]);
            expectAnswer($other, [200, 204]);
            expect(DB::table('personal_access_tokens')->where('name', 'old phone')->count())->toBe(0);
        },
    );
})->with(['use the app', 'delete the account']);

it('answers everyone when many sign in at once', function (): void {
    foreach (range(1, 20) as $round) {
        SimultaneousRequests::emptyTables();
        ($this->clearPictures)();
        saveCode(FakeAppleIdentityProvider::EMAIL);
        $token = savedAccount();

        $results = SimultaneousRequests::together(array_map(
            fn (string $action): ApiRequest => accountRequest($action, $token)->countedInDatabase(),
            ['sign in with Apple', 'sign in with the code', 'send a picture', 'send a picture', 'sign in with Apple', 'rename', 'Apple says it stopped', $round % 2 ? 'delete the account' : 'use the app'],
        ));

        foreach ($results as $result) {
            expectAnswer($result, [200, 204, 401, 422]);
        }
        expectNothingLeftBehind();
    }
});
