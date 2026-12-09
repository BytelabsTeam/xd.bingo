<?php

namespace App\Providers;

use App\Http\Controllers\Api\BroadcastAuthController;
use App\Listeners\HandleReverbClientEvent;
use App\Listeners\HandleReverbConnectionPruned;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Reverb\Events\ConnectionPruned;
use Laravel\Reverb\Events\MessageReceived;

class RealtimeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(MessageReceived::class, HandleReverbClientEvent::class);
        Event::listen(ConnectionPruned::class, HandleReverbConnectionPruned::class);

        Route::middleware(['auth.member', 'account.active'])
            ->prefix('api')
            ->group(function (): void {
                Route::post('broadcasting/auth', [BroadcastAuthController::class, 'authenticate']);
            });
    }
}
