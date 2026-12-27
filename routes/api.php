<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailCodeController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReleaseController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

// Longer numbers don't fit an integer, so they can't be the id of anything.
Route::patterns([
    'item' => '[0-9]{1,18}',
    'discogsId' => '[0-9]{1,18}',
]);

Route::post('auth/email-codes', [EmailCodeController::class, 'store'])->middleware('throttle:email-codes');

Route::prefix('auth')->middleware('throttle:auth')->group(function (): void {
    Route::post('email-codes/verify', [EmailCodeController::class, 'verify']);
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::get('profile', [ProfileController::class, 'show']);
    Route::patch('profile', [ProfileController::class, 'update']);

    Route::prefix('collection')->group(function (): void {
        Route::get('/', [CollectionController::class, 'index']);
        Route::post('items', [CollectionController::class, 'store']);
        Route::delete('items/{item}', [CollectionController::class, 'destroy']);
    });

    Route::prefix('wishlist')->group(function (): void {
        Route::get('/', [WishlistController::class, 'index']);
        Route::post('items', [WishlistController::class, 'store']);
        Route::delete('items/{item}', [WishlistController::class, 'destroy']);
    });

    Route::prefix('releases')->group(function (): void {
        Route::get('search', [ReleaseController::class, 'search']);
        Route::get('barcode/{barcode}', [ReleaseController::class, 'barcode'])
            ->where('barcode', '[ -]*[0-9][0-9 -]{0,39}');
        Route::get('{discogsId}', [ReleaseController::class, 'show']);
    });
});
