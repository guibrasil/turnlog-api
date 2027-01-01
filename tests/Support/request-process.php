<?php

declare(strict_types=1);

/**
 * Sends one request to the API from a process of its own, with its own connection to
 * the database. Tests\Support\RequestProcess starts it, and they talk in lines of JSON.
 */

use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Identity\AppleIdentityProvider;
use App\Identity\GoogleIdentityProvider;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\DisposableDatabase;
use Tests\Support\FakeAppleIdentityProvider;
use Tests\Support\FakeIdentityProvider;

require __DIR__.'/../../vendor/autoload.php';

$say = function (string $event, array $details = []): void {
    fwrite(STDOUT, json_encode(['event' => $event, ...$details], JSON_THROW_ON_ERROR)."\n");
};
// When there is no more, the test has ended and nobody waits for this request.
$waitForLine = fn (): string => fgets(STDIN) ?: exit(1);

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
DisposableDatabase::ensure($app);

DB::connection()->getPdo();
$say('ready');

$job = json_decode($waitForLine(), true, flags: JSON_THROW_ON_ERROR);

config(['cache.default' => $job['cache'], 'filesystems.disks.profile-pictures.root' => $job['pictures'], 'logging.default' => 'null']);
$app->instance(DiscogsClient::class, tap(new FakeDiscogsClient, function (FakeDiscogsClient $discogs) use ($job): void {
    foreach ($job['discogs'] as $release) {
        $discogs->fakeRelease($release['id'], $release);
    }
}));
$app->instance(GoogleIdentityProvider::class, new FakeIdentityProvider);
$app->instance(AppleIdentityProvider::class, new FakeAppleIdentityProvider);

$errors = [];
Event::listen(function (MessageLogged $message) use (&$errors): void {
    $errors[] = $message->message;
});

$queries = [];
DB::listen(function (QueryExecuted $query) use (&$queries, $job, $say, $waitForLine): void {
    $queries[] = $query->sql;

    if (count($queries) === $job['pause_after']) {
        $say('paused', ['query' => $query->sql]);
        $waitForLine();
    }
});

$request = Request::create($job['uri'], $job['method'], server: [
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_AUTHORIZATION' => "Bearer {$job['token']}",
    'CONTENT_TYPE' => $job['type'],
], content: base64_decode($job['content']));

$kernel = $app->make(HttpKernel::class);
$response = $kernel->handle($request);
// What runs after the answer is sent, such as deleting old tokens.
$kernel->terminate($request, $response);

$say('done', [
    'status' => $response->getStatusCode(),
    'body' => json_decode((string) $response->getContent(), true),
    'errors' => $errors,
    'queries' => $queries,
]);
