<?php

use App\Http\Controllers\ContentReactionController;
use App\Http\Controllers\CurrentUserController;
use App\Http\Controllers\LinkCardController;
use App\Http\Controllers\OAuthAccountController;
use App\Http\Controllers\OAuthLoginController;
use App\Http\Controllers\PlyCommentController;
use App\Http\Controllers\PlyController;
use App\Http\Controllers\SearchController;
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

Route::get('/cards', [LinkCardController::class, 'index'])->name('api.cards.index');
Route::get('/search', SearchController::class)->name('api.search');
Route::get('/feed', [PlyController::class, 'feed'])->name('api.feed.index');
Route::get('/cards/{linkCard}', [LinkCardController::class, 'show'])->name('api.cards.show');
Route::get('/cards/{linkCard}/plys', [PlyController::class, 'index'])
    ->name('api.cards.plys.index');
Route::get('/plys/{ply}', [PlyController::class, 'show'])->withTrashed()->name('api.plys.show');

Route::middleware(['auth:sanctum', 'user.not-deleted'])->group(function (): void {
    Route::post('/cards', [LinkCardController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('api.cards.store');
    Route::put('/cards/{linkCard}/rating', [PlyController::class, 'updateRating'])
        ->middleware('throttle:30,1')
        ->name('api.cards.rating.update');
    Route::post('/cards/{linkCard}/plys', [PlyController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('api.cards.plys.store');
    Route::post('/plys/{ply}/comments', [PlyCommentController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('api.plys.comments.store');
    Route::delete('/plys/{ply}', [PlyController::class, 'destroy'])
        ->name('api.plys.destroy');
    Route::delete('/ply-comments/{plyComment}', [PlyCommentController::class, 'destroy'])
        ->name('api.ply-comments.destroy');
    Route::delete('/plys/{ply}/attachments', [PlyController::class, 'destroyAttachments'])
        ->name('api.plys.attachments.destroy');
    Route::delete('/ply-comments/{plyComment}/attachments', [PlyCommentController::class, 'destroyAttachments'])
        ->name('api.ply-comments.attachments.destroy');
    Route::patch('/plys/{ply}/reaction', [ContentReactionController::class, 'updatePly'])
        ->middleware('throttle:120,1')
        ->name('api.plys.reaction.update');
    Route::patch('/ply-comments/{plyComment}/reaction', [ContentReactionController::class, 'updatePlyComment'])
        ->middleware('throttle:120,1')
        ->name('api.ply-comments.reaction.update');
});
