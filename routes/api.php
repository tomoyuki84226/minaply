<?php

use App\Http\Controllers\CurrentUserController;
use App\Http\Controllers\OAuthAccountController;
use App\Http\Controllers\OAuthLoginController;
use App\Http\Controllers\UserProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:oauth-start')->group(function (): void {
    Route::post('/oauth/x/authorization-url', [OAuthLoginController::class, 'xAuthorizationUrl'])
        ->name('api.oauth.x.authorization-url');
    Route::post('/oauth/discord/authorization-url', [OAuthLoginController::class, 'discordAuthorizationUrl'])
        ->name('api.oauth.discord.authorization-url');
    Route::post('/oauth/google/authorization-url', [OAuthLoginController::class, 'googleAuthorizationUrl'])
        ->name('api.oauth.google.authorization-url');
});

Route::get('/me', [CurrentUserController::class, 'me'])
    ->middleware(['auth:sanctum', 'user.not-deleted'])
    ->name('api.me.show');

Route::post('/logout', [OAuthLoginController::class, 'logout'])
    ->middleware(['auth:sanctum', 'user.not-deleted'])
    ->name('api.logout');

Route::get('/users/{userId}', [UserProfileController::class, 'show'])
    ->name('api.users.show');

Route::patch('/users/{userId}/status', [UserProfileController::class, 'updateStatus'])
    ->middleware(['auth:sanctum', 'user.not-deleted'])
    ->name('api.users.status.update');

Route::post('/me', [CurrentUserController::class, 'update'])
    ->middleware(['auth:sanctum', 'user.not-deleted'])
    ->name('api.me.update');

Route::delete('/oauth/accounts/{provider}', [OAuthAccountController::class, 'destroy'])
    ->middleware(['auth:sanctum', 'user.not-deleted'])
    ->name('api.oauth.accounts.destroy');
