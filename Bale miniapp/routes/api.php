<?php

use App\Http\Controllers\Api\Dev\DevAccountSwitchController;
use App\Http\Controllers\Api\Dev\DevBotPreviewController;
use App\Http\Controllers\Api\MiniApp\AiOnboardingController;
use App\Http\Controllers\Api\MiniApp\ChatController;
use App\Http\Controllers\Api\MiniApp\ProfileController;
use App\Http\Controllers\Api\MiniApp\RealtimeProxyController;
use App\Http\Controllers\Api\MiniApp\ReferralShareController;
use App\Http\Controllers\Api\MiniApp\SessionOpenController;
use App\Http\Controllers\Api\MiniApp\SupportController;
use App\Http\Controllers\Api\TelegramAuthController;
use Illuminate\Support\Facades\Route;

/*
| Mini App auth — validates Bale initData and mints a Core Sanctum member token.
*/
Route::post('/auth/bale', TelegramAuthController::class);
Route::post('/auth/telegram', TelegramAuthController::class);

/*
| Bale-only platform routes. Product APIs live on Core; do not re-add proxies here
| except realtime HTTP allowlist — browser → Core is often flaky from Bale WebView
| on Iranian networks, while PHP on this host can still reach Core.
*/
Route::middleware('miniapp.auth')->group(function (): void {
    // /start-like welcome so the bot chat stays near the top of Telegram's list.
    Route::post('/miniapp/session-open', SessionOpenController::class);

    Route::get('/miniapp/realtime/config', [RealtimeProxyController::class, 'config']);
    Route::post('/miniapp/broadcasting/auth', [RealtimeProxyController::class, 'broadcastingAuth']);

    Route::prefix('miniapp/onboarding')->group(function (): void {
        // Telegram Bot API photo import → Core multipart (HTTP allowlist).
        Route::post('/photos/telegram-import', [AiOnboardingController::class, 'importTelegramPhoto']);
        Route::get('/photos/telegram-check', [AiOnboardingController::class, 'checkTelegramPhoto']);
    });

    Route::prefix('miniapp/stranger')->group(function (): void {
        Route::patch('/profile/random-search-incomplete-ack', [ProfileController::class, 'randomSearchIncompleteAck']);
        Route::post('/support/contact', [SupportController::class, 'contact']);
        Route::post('/referral/prepare-share', [ReferralShareController::class, 'prepare']);
    });

    Route::prefix('miniapp/chat')->group(function (): void {
        Route::put('/presence', [ChatController::class, 'updatePresence']);
        Route::delete('/presence', [ChatController::class, 'clearPresence']);
    });
});

Route::prefix('dev/bot-preview')->group(function (): void {
    Route::get('/', [DevBotPreviewController::class, 'show']);
    Route::post('/', [DevBotPreviewController::class, 'store']);
});

Route::post('/dev/account-switch', DevAccountSwitchController::class);
