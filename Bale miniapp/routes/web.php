<?php

use App\Http\Controllers\Api\HostSetupController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/internal/setup/migrate', [HostSetupController::class, 'migrate']);
Route::get('/internal/setup/restart', [HostSetupController::class, 'restart']);
Route::get('/internal/setup/clear-cache', [HostSetupController::class, 'restart']);

/*
| Mini App SPA — React Router owns the path after /miniapp/.
| Pages (examples): /miniapp/profile, /miniapp/profile_edit, /miniapp/chat,
| /miniapp/chat/{id}, /miniapp/discover, /miniapp/wallet, …
*/
Route::view('/miniapp/{any?}', 'app')->where('any', '.*')->name('miniapp');
Route::view('/dev/{any?}', 'app')->where('any', '.*')->name('dev');
