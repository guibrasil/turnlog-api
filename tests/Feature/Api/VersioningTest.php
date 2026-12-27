<?php

declare(strict_types=1);

use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;

it('serves every API route under /api/v1', function (): void {
    $uris = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RegisteredRoute $route): bool => in_array('api', $route->gatherMiddleware(), strict: true))
        ->map(fn (RegisteredRoute $route): string => $route->uri());

    expect($uris)->not->toBeEmpty()
        ->each->toStartWith('api/v1/');
});

it('no longer answers on the unversioned addresses', function (string $method, string $uri): void {
    $this->json($method, $uri)
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
})->with([
    ['POST', '/api/auth/email-codes'],
    ['POST', '/api/auth/email-codes/verify'],
    ['POST', '/api/auth/logout'],
    ['GET', '/api/profile'],
    ['GET', '/api/collection'],
    ['GET', '/api/wishlist'],
    ['GET', '/api/releases/search'],
]);

it('keeps the health check outside the versioned API', function (): void {
    $this->get('/up')->assertOk();
});
