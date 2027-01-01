<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\EmailCode;
use App\Models\Play;
use App\Models\Release;
use App\Services\ProfilePictureStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Support\RequestResult;
use Tests\Support\SimultaneousRequests;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // So that deleting a test's account never deletes a picture of the local copy.
    ->beforeEach(fn () => Storage::fake(ProfilePictureStore::DISK))
    ->in('Feature');

pest()->extend(TestCase::class)
    // They build their own tables, so the next test that needs the usual ones makes them again.
    ->beforeEach(fn () => RefreshDatabaseState::$migrated = false)
    ->in('Migrations');

// No transaction, because a server has none around a request either. They run only when asked for.
pest()->extend(TestCase::class)
    ->beforeEach(function (): void {
        $this->artisan('migrate:fresh');
        RefreshDatabaseState::$migrated = false;
    })
    ->in('Speed');

// Only bin/test-mariadb runs these. Other processes must see what they save, so they can't undo it with a transaction.
pest()->extend(TestCase::class)
    ->beforeEach(function (): void {
        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh');
            RefreshDatabaseState::$migrated = true;
        }

        Storage::fake(ProfilePictureStore::DISK);
    })
    ->afterEach(function (): void {
        SimultaneousRequests::emptyTables();
    })
    ->in('Concurrency');

/** Runs the action with the normal log going to a new file, and returns what was written. */
function logWrittenDuring(Closure $action): string
{
    $path = tempnam(sys_get_temp_dir(), 'turnlog-log-');
    config(['logging.default' => 'single', 'logging.channels.single.path' => $path, 'logging.channels.single.level' => 'debug']);

    try {
        $action();

        return (string) file_get_contents($path);
    } finally {
        unlink($path);
    }
}

/**
 * Saves a code as if it had just been emailed.
 *
 * @param  array<string, mixed>  $attributes
 */
function saveCode(string $email = 'alex@example.com', string $code = '012345', array $attributes = []): EmailCode
{
    return EmailCode::create([
        'email' => $email,
        'code_hash' => EmailCode::hashOf($email, $code),
        'attempts' => 0,
        'expires_at' => now()->addMinutes(10),
        ...$attributes,
    ]);
}

/** @param array<string, mixed> $changes */
function verifyCode(#[SensitiveParameter] string $code = '012345', array $changes = []): TestResponse
{
    return test()->postJson('/api/v1/auth/email-codes/verify', [
        'email' => 'alex@example.com',
        'code' => $code,
        'device_name' => 'iPhone',
        ...$changes,
    ]);
}

/**
 * A record that can be suggested.
 *
 * @param  array<string, mixed>  $release
 * @param  list<string>  $plays  When it was played.
 */
function suggestible(Collection $collection, array $release = [], array $plays = []): CollectionItem
{
    $item = CollectionItem::factory()->for($collection)->for(Release::factory()->state($release))->create();

    foreach ($plays as $playedAt) {
        Play::factory()->for($item)->create(['played_at' => $playedAt]);
    }

    return $item;
}

/**
 * @param  array<string, mixed>  $moment
 * @return array{suggestions: list<array<string, mixed>>, has_more: bool}
 */
function suggestions(array $moment = []): array
{
    return test()->postJson('/api/v1/suggestions', $moment)->assertOk()->json('data');
}

/**
 * @param  array<string, mixed>  $moment
 * @return list<int> The ids of the records, best first.
 */
function suggestedIds(array $moment = []): array
{
    return array_column(array_column(suggestions($moment)['suggestions'], 'item'), 'id');
}

/**
 * @param  array<string, mixed>  $moment
 * @return list<array<string, string>>
 */
function reasonsFor(CollectionItem $item, array $moment = []): array
{
    return array_column(
        array_map(fn (array $suggestion): array => [$suggestion['item']['id'], $suggestion['reasons']], suggestions($moment)['suggestions']),
        1,
        0,
    )[$item->id];
}

/** The same text on every database, because MariaDB quotes names with ` and SQLite with ". */
function plainSql(string $sql): string
{
    return str_replace('`', '"', $sql);
}

/** @return list<string> Since DB::enableQueryLog(). */
function queriesRun(): array
{
    return array_map(plainSql(...), array_column(DB::getQueryLog(), 'query'));
}

/**
 * Makes the database refuse new tokens, as if a sign-in failed halfway.
 *
 * Changing a table instead would make MariaDB save what the test has done so far.
 *
 * @return Closure(): void Allows them again.
 */
function refuseNewTokens(): Closure
{
    $refuses = true;
    PersonalAccessToken::creating(function (PersonalAccessToken $token) use (&$refuses): void {
        if ($refuses) {
            $token->name = null;
        }
    });

    return function () use (&$refuses): void {
        $refuses = false;
    };
}

/** Makes suggestions repeatable: the same seed always gives the same luck. */
function useLuck(int $seed): void
{
    app()->instance(Randomizer::class, new Randomizer(new Mt19937($seed)));
}

/**
 * Nothing failed, not even after the answer was sent.
 *
 * @param  non-empty-list<int>  $statuses
 */
function expectAnswer(RequestResult $result, array $statuses): void
{
    expect($result->errors)->toBe([])
        ->and($result->status)->toBeIn($statuses);
}
