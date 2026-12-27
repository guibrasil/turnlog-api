<?php

declare(strict_types=1);

use App\Models\EmailCode;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/** @param array<string, mixed> $dates */
function tokenWithDates(User $user, string $name, array $dates): string
{
    $token = $user->createToken($name);
    $token->accessToken->forceFill($dates)->save();

    return $token->plainTextToken;
}

function profileWith(string $token): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withToken($token)->getJson('/api/v1/profile');
}

beforeEach(function (): void {
    $this->freezeSecond();
    $this->user = User::factory()->create(['email' => 'alex@example.com']);
});

it('refuses a token that was last used more than 180 days ago', function (): void {
    $token = tokenWithDates($this->user, 'iPhone', [
        'created_at' => now()->subYear(),
        'last_used_at' => now()->subDays(180)->subSecond(),
    ]);

    profileWith($token)->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    profileWith($token)->assertUnauthorized();
});

it('refuses a token that was never used and is older than 180 days', function (): void {
    $token = tokenWithDates($this->user, 'iPhone', ['created_at' => now()->subDays(180)->subSecond()]);

    profileWith($token)->assertUnauthorized();
});

it('starts the 180 days again each time a token is used', function (): void {
    $token = tokenWithDates($this->user, 'iPhone', [
        'created_at' => now()->subYear(),
        'last_used_at' => now()->subDays(179),
    ]);

    profileWith($token)->assertOk();
    $this->travel(179)->days();
    profileWith($token)->assertOk();
    $this->travel(181)->days();
    profileWith($token)->assertUnauthorized();
});

it('deletes old tokens and codes of everyone when someone signs in', function (): void {
    $other = User::factory()->create();
    tokenWithDates($other, 'unused', ['created_at' => now()->subYear(), 'last_used_at' => now()->subDays(181)]);
    tokenWithDates($other, 'never used', ['created_at' => now()->subDays(181)]);
    tokenWithDates($other, 'in use', ['created_at' => now()->subYear(), 'last_used_at' => now()->subDays(179)]);
    tokenWithDates($other, 'new', ['created_at' => now()->subDays(179)]);
    saveCode('old@example.com', attributes: ['expires_at' => now()->subHours(25)]);
    saveCode('recent@example.com', attributes: ['expires_at' => now()->subHours(23)]);
    saveCode();

    verifyCode()->assertOk();

    expect($other->tokens()->pluck('name')->all())->toBe(['in use', 'new'])
        ->and($this->user->tokens()->count())->toBe(1)
        ->and(EmailCode::orderBy('email')->pluck('email')->all())->toBe(['alex@example.com', 'recent@example.com']);
});

it('deletes nothing when a code is refused', function (): void {
    tokenWithDates($this->user, 'unused', ['created_at' => now()->subYear()]);
    saveCode();

    verifyCode('999999')->assertUnprocessable();

    expect($this->user->tokens()->count())->toBe(1);
});
