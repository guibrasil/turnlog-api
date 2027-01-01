<?php

declare(strict_types=1);

use App\Models\EmailCode;
use App\Models\Release;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->deleteAccount = fn () => DB::table('users')->delete();
});

it('answers signed out when the account is deleted before a record is saved', function (): void {
    DB::listen(function (QueryExecuted $query): void {
        if (str_starts_with(plainSql($query->sql), 'select * from "collections"')) {
            ($this->deleteAccount)();
        }
    });

    $log = logWrittenDuring(fn () => $this->postJson('/api/v1/collection/items', ['discogs_id' => Release::factory()->create()->discogs_id])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated'));

    expect($log)->toBe('');
});

it('still answers a new name when the account is deleted just after', function (): void {
    User::updated($this->deleteAccount);

    $this->patchJson('/api/v1/profile', ['name' => 'Sam'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Sam')
        ->assertJsonPath('data.collection_count', 0);
});

it('refuses a code that is deleted with its account', function (): void {
    saveCode();
    EmailCode::retrieved(fn () => DB::table('email_codes')->delete());

    verifyCode()->assertUnprocessable()->assertJsonPath('error.code', 'code_invalid');
});

it('still reports the same error as a fault while the account exists', function (): void {
    Route::get('/api/v1/broken', fn () => DB::table('collections')->insert(['user_id' => $this->user->id + 1]));

    $log = logWrittenDuring(fn () => $this->getJson('/api/v1/broken')->assertServerError());

    expect($log)->toContain('QueryException');
});
