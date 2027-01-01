<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AppleNotificationController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailCodeController;
use App\Http\Controllers\Auth\SocialSignInController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfilePictureController;
use App\Http\Controllers\ReleaseController;
use App\Http\Controllers\SuggestionController;
use App\Http\Controllers\WishlistController;
use App\Http\Middleware\RefuseLargeFiles;
use App\Http\Middleware\ThrottleOneAtATime;
use Illuminate\Support\Facades\Route;

// Longer numbers don't fit an integer, so they can't be the id of anything.
Route::patterns([
    'item' => '[0-9]{1,18}',
    'play' => '[0-9]{1,18}',
    'discogsId' => '[0-9]{1,18}',
]);

Route::post('auth/email-codes', [EmailCodeController::class, 'store'])
    ->middleware(ThrottleOneAtATime::class.':email-codes');

// Called by Apple's servers. The limit for signing in could make us miss some.
Route::post('auth/apple/notifications', [AppleNotificationController::class, 'store'])
    ->middleware('throttle:apple-notifications');

Route::prefix('auth')->middleware('throttle:auth')->group(function (): void {
    Route::post('email-codes/verify', [EmailCodeController::class, 'verify']);
    Route::post('apple', [SocialSignInController::class, 'apple']);
    Route::post('google', [SocialSignInController::class, 'google']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::get('profile', [ProfileController::class, 'show']);
    Route::patch('profile', [ProfileController::class, 'update']);
    Route::delete('profile', [ProfileController::class, 'destroy']);
    Route::get('profile/stats', [ProfileController::class, 'stats']);

    Route::prefix('profile/picture')->group(function (): void {
        // One at a time, because opening a picture can take a lot of memory.
        Route::put('/', [ProfilePictureController::class, 'update'])
            ->middleware([ThrottleOneAtATime::class.':profile-picture', RefuseLargeFiles::class]);
        Route::delete('/', [ProfilePictureController::class, 'destroy']);
        Route::get('{version}', [ProfilePictureController::class, 'show'])
            ->where('version', '[0-9A-Za-z]{40}')
            ->name('profile.picture');
    });

    Route::prefix('collection')->group(function (): void {
        Route::get('/', [CollectionController::class, 'index']);
        Route::get('export', [CollectionController::class, 'export'])
            ->middleware('throttle:collection-export');
        Route::get('highlights', [CollectionController::class, 'highlights']);
        Route::post('items', [CollectionController::class, 'store']);
        Route::delete('items/{item}', [CollectionController::class, 'destroy']);
        Route::post('items/{item}/plays', [PlayController::class, 'store']);
        Route::delete('items/{item}/plays/{play}', [PlayController::class, 'destroy']);
    });

    // POST, so that the mood and weather aren't in the address, which access logs keep.
    Route::post('suggestions', SuggestionController::class);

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
