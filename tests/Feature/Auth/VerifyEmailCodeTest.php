<?php

declare(strict_types=1);

use App\Exceptions\EmailCodeException;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\EmailCode;
use App\Models\User;
use App\Services\EmailCodeService;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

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

/** Runs the action once, just after the next request has read the code. */
function duringNextCheck(Closure $action): void
{
    $done = false;
    EmailCode::retrieved(function () use (&$done, $action): void {
        if ($done === false) {
            $done = true;
            $action();
        }
    });
}

afterEach(fn () => EmailCode::flushEventListeners());

describe('a correct code', function (): void {
    it('creates the account the first time', function (): void {
        $this->travelTo('2026-12-27 10:00:00');
        saveCode();

        $response = verifyCode()->assertOk();

        $user = User::sole();
        $response->assertExactJson(['data' => [
            'token' => $response->json('data.token'),
            'is_new_user' => true,
            'user' => [
                'id' => $user->id,
                'name' => null,
                'email' => 'alex@example.com',
                'email_verified_at' => '2026-12-27T10:00:00Z',
                'providers' => ['email'],
                'created_at' => '2026-12-27T10:00:00Z',
            ],
        ]]);
        expect($user->tokens()->sole()->name)->toBe('iPhone');
    });

    it('gives a token that works', function (): void {
        saveCode();

        $token = verifyCode()->json('data.token');

        $this->withToken($token)->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('data.email', 'alex@example.com');
    });

    it('signs in to an existing account and leaves other devices signed in', function (): void {
        $user = User::factory()->create(['email' => 'alex@example.com', 'name' => 'Alex']);
        $user->createToken('iPad');
        saveCode();

        verifyCode()
            ->assertOk()
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.name', 'Alex');

        expect($user->tokens()->pluck('name')->all())->toBe(['iPad', 'iPhone']);
    });

    it('accepts the email in any case', function (): void {
        $user = User::factory()->create(['email' => 'alex@example.com']);
        saveCode();

        verifyCode(changes: ['email' => ' ALEX@Example.com '])->assertOk()->assertJsonPath('data.user.id', $user->id);
    });

    it('confirms an older account, keeps its records and stops its earlier tokens', function (): void {
        $user = User::factory()->unverified()->create(['email' => 'alex@example.com']);
        $collection = Collection::factory()->create(['user_id' => $user->id]);
        CollectionItem::factory()->create(['collection_id' => $collection->id]);
        $oldToken = $user->createToken('api')->plainTextToken;
        $otherToken = User::factory()->unverified()->create()->createToken('api')->plainTextToken;
        saveCode();

        $newToken = verifyCode()->assertOk()->assertJsonPath('data.is_new_user', false)->json('data.token');

        expect($user->fresh()->email_verified_at)->not->toBeNull();
        $profile = function (string $token): TestResponse {
            $this->app['auth']->forgetGuards();

            return $this->withToken($token)->getJson('/api/v1/profile');
        };
        $profile($oldToken)->assertUnauthorized();
        $profile($otherToken)->assertOk();
        $profile($newToken)->assertOk()->assertJsonPath('data.collection_count', 1);
    });

    it('still works on the fifth try', function (): void {
        saveCode(attributes: ['attempts' => 4]);

        verifyCode()->assertOk();
    });
});

describe('a refused code', function (): void {
    afterEach(function (): void {
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('users', 0);
    });

    it('is code_invalid when it is wrong', function (): void {
        saveCode();

        verifyCode('999999')->assertUnprocessable()->assertExactJson(['error' => [
            'code' => 'code_invalid',
            'message' => 'This code is not correct.',
            'fields' => [],
        ]]);

        expect(EmailCode::sole()->attempts)->toBe(1);
    });

    it('is code_invalid when none was requested', function (): void {
        verifyCode()->assertUnprocessable()->assertJsonPath('error.code', 'code_invalid');
    });

    it('is code_invalid when it belongs to another address', function (): void {
        saveCode('sam@example.com');
        saveCode('alex@example.com', '555555');

        verifyCode()->assertUnprocessable()->assertJsonPath('error.code', 'code_invalid');
    });

    it('is code_invalid when it was already used', function (): void {
        saveCode(attributes: ['used_at' => now()]);

        verifyCode()->assertUnprocessable()->assertJsonPath('error.code', 'code_invalid');
    });

    it('is code_expired after 10 minutes', function (string $code): void {
        $this->freezeSecond();
        saveCode();
        $this->travel(10)->minutes();

        verifyCode($code)->assertUnprocessable()->assertJsonPath('error.code', 'code_expired');
    })->with(['correct' => '012345', 'wrong' => '999999']);

    it('is code_attempts_exceeded from the fifth wrong try, even if then correct', function (): void {
        saveCode();

        foreach (range(1, 4) as $try) {
            verifyCode('999999')->assertJsonPath('error.code', 'code_invalid');
        }

        verifyCode('999999')->assertUnprocessable()->assertJsonPath('error.code', 'code_attempts_exceeded');
        verifyCode()->assertUnprocessable()->assertJsonPath('error.code', 'code_attempts_exceeded');
        expect(EmailCode::sole()->attempts)->toBe(5);
    });

    it('is validation_failed without using a try when the request is incomplete', function (array $changes, string $field): void {
        saveCode();

        verifyCode(changes: $changes)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonValidationErrors([$field], 'error.fields');

        expect(EmailCode::sole()->attempts)->toBe(0);
    })->with([
        'no email' => [['email' => null], 'email'],
        'a lookalike email' => [['email' => 'aléx@example.com'], 'email'],
        'no code' => [['code' => null], 'code'],
        'a short code' => [['code' => '12345'], 'code'],
        'letters' => [['code' => 'abcdef'], 'code'],
        'a number instead of text' => [['code' => 123456], 'code'],
        'no device name' => [['device_name' => null], 'device_name'],
        'a long device name' => [['device_name' => str_repeat('a', 256)], 'device_name'],
    ]);
});

it('works only once', function (): void {
    saveCode();
    verifyCode()->assertOk();

    verifyCode()->assertUnprocessable()->assertJsonPath('error.code', 'code_invalid');

    $this->assertDatabaseCount('personal_access_tokens', 1);
});

describe('two requests at the same moment', function (): void {
    it('sign in only once with one code', function (): void {
        saveCode();
        $service = app(EmailCodeService::class);
        duringNextCheck(fn () => $service->signIn('alex@example.com', '012345', 'iPad'));

        expect(fn () => $service->signIn('alex@example.com', '012345', 'iPhone'))->toThrow(EmailCodeException::class);

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseCount('users', 1);
    });

    it('sign in only once when both have passed the check', function (): void {
        saveCode();
        Event::listen(TransactionBeginning::class, fn () => EmailCode::query()->update(['used_at' => now()]));

        verifyCode()->assertUnprocessable()->assertJsonPath('error.code', 'code_invalid');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('users', 0);
    });

    it('both count as tries', function (): void {
        saveCode(attributes: ['attempts' => 3]);
        duringNextCheck(fn () => verifyCode('888888')->assertJsonPath('error.code', 'code_invalid'));

        verifyCode('999999')->assertJsonPath('error.code', 'code_attempts_exceeded');

        expect(EmailCode::sole()->attempts)->toBe(5);
    });

    it('cannot pass the limit of 5 tries', function (): void {
        saveCode(attributes: ['attempts' => 4]);
        duringNextCheck(fn () => verifyCode('888888')->assertJsonPath('error.code', 'code_attempts_exceeded'));

        verifyCode()->assertJsonPath('error.code', 'code_attempts_exceeded');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    });

    it('refuse the old code when a new one replaces it', function (): void {
        saveCode();
        duringNextCheck(fn () => EmailCode::query()->update([
            'code_hash' => EmailCode::hashOf('alex@example.com', '777777'),
            'attempts' => 0,
        ]));

        verifyCode()->assertJsonPath('error.code', 'code_invalid');

        expect(EmailCode::sole())->attempts->toBe(0)->used_at->toBeNull();
    });
});

it('saves nothing and logs no code when signing in fails halfway', function (): void {
    ini_set('zend.exception_ignore_args', '0');
    saveCode(code: '483920');
    Schema::rename('personal_access_tokens', 'moved_tokens');

    $log = logWrittenDuring(fn () => verifyCode('483920')
        ->assertInternalServerError()
        ->assertJsonPath('error.code', 'server_error'));

    Schema::rename('moved_tokens', 'personal_access_tokens');
    expect($log)->toContain('personal_access_tokens')->not->toContain('483920');
    $this->assertDatabaseCount('users', 0);
    verifyCode('483920')->assertOk();
});

it('writes nothing in the log when a code is refused', function (): void {
    saveCode();

    expect(logWrittenDuring(fn () => verifyCode('999999')->assertUnprocessable()))->toBe('');
});

it('limits the checks from one IP address', function (): void {
    foreach (range(1, 10) as $try) {
        verifyCode(changes: ['email' => "person{$try}@example.com"])->assertUnprocessable();
    }

    verifyCode()->assertTooManyRequests()->assertJsonPath('error.code', 'too_many_requests');
});

it('changes saved emails to lowercase', function (): void {
    $id = DB::table('users')->insertGetId(['name' => 'Alex', 'email' => 'Alex@Example.COM', 'password' => 'hash']);

    (require database_path('migrations/2026_12_27_140002_lowercase_user_emails.php'))->up();

    expect(User::find($id)->email)->toBe('alex@example.com');
});
