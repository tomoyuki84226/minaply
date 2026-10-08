<?php

use App\Http\Controllers\OAuthLoginController;
use App\Http\Controllers\TestLoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/oa_callback/x', [OAuthLoginController::class, 'xCallback'])
    ->middleware('throttle:oauth-callback')
    ->name('oauth.x.callback');

Route::get('/oa_callback/discord', [OAuthLoginController::class, 'discordCallback'])
    ->middleware('throttle:oauth-callback')
    ->name('oauth.discord.callback');

Route::get('/oa_callback/google', [OAuthLoginController::class, 'googleCallback'])
    ->middleware('throttle:oauth-callback')
    ->name('oauth.google.callback');

Route::middleware('test-login.enabled')->group(function () {
    Route::get('/test-login', [TestLoginController::class, 'index'])->name('test-login.index');
    Route::post('/test-login', [TestLoginController::class, 'login'])->name('test-login.login');
});

Route::get('/{path}', function () {
    return view('welcome');
})->where('path', '^(?!api(?:/|$)).+')->name('spa');
