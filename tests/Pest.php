<?php

declare(strict_types=1);

use App\Models\EmailCode;
use App\Services\ProfilePictureStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // So that deleting a test's account never deletes a picture of the local copy.
    ->beforeEach(fn () => Storage::fake(ProfilePictureStore::DISK))
    ->in('Feature');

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
