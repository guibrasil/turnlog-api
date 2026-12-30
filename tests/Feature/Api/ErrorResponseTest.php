<?php

declare(strict_types=1);

use App\Enums\ErrorCode;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

/** Registers a route that fails, for errors that no real endpoint raises on demand. */
function failingRoute(Closure $action): string
{
    Route::middleware('api')->get('/api/v1/testing/failure', $action);

    return '/api/v1/testing/failure';
}

/** Checks the raw body too, because an empty `fields` must be `{}` and never `[]`. */
function assertPlainError(TestResponse $response, int $status, ErrorCode $code): void
{
    $response->assertStatus($status)->assertExactJson(['error' => [
        'code' => $code->value,
        'message' => $code->message(),
        'fields' => [],
    ]]);

    expect($response->getContent())->toContain('"fields":{}');
}

it('publishes a fixed set of codes', function (): void {
    expect(array_column(ErrorCode::cases(), 'value'))->toEqualCanonicalizing([
        'bad_request',
        'unauthenticated',
        'forbidden',
        'not_found',
        'validation_failed',
        'too_many_requests',
        'discogs_unavailable',
        'server_error',
        'code_invalid',
        'code_expired',
        'code_attempts_exceeded',
        'identity_token_invalid',
        'email_not_verified',
        'sign_in_unavailable',
        'image_not_supported',
        'file_too_large',
    ]);
});

it('returns unauthenticated without a token', function (): void {
    assertPlainError($this->getJson('/api/v1/profile'), 401, ErrorCode::Unauthenticated);
});

it('returns unauthenticated when the request does not ask for JSON', function (): void {
    assertPlainError($this->get('/api/v1/profile'), 401, ErrorCode::Unauthenticated);
});

it('returns forbidden when an action is not allowed', function (): void {
    $uri = failingRoute(fn () => throw new AuthorizationException('Policy detail'));

    assertPlainError($this->getJson($uri), 403, ErrorCode::Forbidden);
});

it('returns not_found for an unknown address', function (): void {
    assertPlainError($this->getJson('/api/v1/unknown'), 404, ErrorCode::NotFound);
});

it('returns not_found for a missing record without naming the model', function (): void {
    $this->actingAs(User::factory()->create(), 'sanctum');

    assertPlainError($this->deleteJson('/api/v1/collection/items/999'), 404, ErrorCode::NotFound);
});

it('returns validation_failed with the reasons for each field', function (): void {
    $this->postJson('/api/v1/auth/email-codes/verify', ['email' => 'not-an-email'])
        ->assertUnprocessable()
        ->assertExactJson(['error' => [
            'code' => 'validation_failed',
            'message' => ErrorCode::ValidationFailed->message(),
            'fields' => [
                'email' => ['The email field must be a valid email address.'],
                'code' => ['The code field is required.'],
                'device_name' => ['The device name field is required.'],
            ],
        ]]);
});

it('returns too_many_requests with a Retry-After header', function (): void {
    foreach (range(1, 10) as $attempt) {
        $this->postJson('/api/v1/auth/email-codes/verify')->assertUnprocessable();
    }

    $response = $this->postJson('/api/v1/auth/email-codes/verify');

    assertPlainError($response, 429, ErrorCode::TooManyRequests);
    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60);
});

it('returns bad_request with the original status for other client errors', function (): void {
    $response = $this->getJson('/api/v1/auth/email-codes/verify');

    assertPlainError($response, 405, ErrorCode::BadRequest);
    $response->assertHeader('Allow', 'POST');
});

it('returns server_error with the original status for other server errors', function (): void {
    assertPlainError($this->getJson(failingRoute(fn () => abort(503, 'Detail'))), 503, ErrorCode::ServerError);
});

it('returns server_error without internal details', function (bool $debug): void {
    config(['app.debug' => $debug]);

    assertPlainError(
        $this->getJson(failingRoute(fn () => throw new RuntimeException('Secret detail'))),
        500,
        ErrorCode::ServerError,
    );
})->with(['debug off' => false, 'debug on' => true]);

it('returns server_error without SQL when a query fails', function (): void {
    config(['app.debug' => true]);

    assertPlainError(
        $this->getJson(failingRoute(fn () => DB::select('select * from missing_table'))),
        500,
        ErrorCode::ServerError,
    );
});

it('leaves web pages with their normal error page', function (): void {
    $response = $this->get('/unknown-page')->assertNotFound();

    expect($response->headers->get('Content-Type'))->toContain('text/html');
});
