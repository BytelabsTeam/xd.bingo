<?php

use App\Http\Controllers\Api\NahsenasWebhookController;
use App\Http\Controllers\Api\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhook', NahsenasWebhookController::class)->name('nahsenas.webhook');

Route::post('bale/webhook', TelegramWebhookController::class)
    ->name('bale.webhook');
Route::post('telegram/webhook', TelegramWebhookController::class)
    ->name('telegram.webhook');
