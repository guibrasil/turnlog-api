<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;

describe('logout', function (): void {
    it('revokes only the current token', function (): void {
        $user = User::factory()->create();
        $user->createToken('iPad');
        $token = $user->createToken('iPhone')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

        expect($user->tokens()->pluck('name')->all())->toBe(['iPad']);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/profile')->assertUnauthorized();
    });

    it('requires authentication', function (): void {
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
    });
});

describe('passwords', function (): void {
    it('can no longer be used to sign up or sign in', function (string $uri): void {
        $this->postJson($uri, [
            'name' => 'Alex',
            'email' => 'alex@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertDatabaseCount('users', 0);
    })->with(['/api/v1/auth/register', '/api/v1/auth/login']);

    it('are erased from older accounts, and nothing else changes', function (): void {
        DB::table('users')->insert([
            'name' => 'Alex',
            'email' => 'alex@example.com',
            'password' => 'hash',
            'created_at' => '2026-09-20 10:00:00',
        ]);
        $before = (array) DB::table('users')->sole();

        (require database_path('migrations/2026_12_27_140003_erase_passwords.php'))->up();

        expect((array) DB::table('users')->sole())->toBe([...$before, 'password' => null]);
    });
});
