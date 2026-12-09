<?php

use App\Http\Controllers\PaymentReturnController;
use Illuminate\Support\Facades\Route;

// Gateway return landing: BluePay redirects the buyer here after payment with
// ?invoice_id=..., and we bounce them back to the originating platform's
// return_url when there is one. Must precede the SPA catch-all below.
Route::get('/wallet', PaymentReturnController::class);
Route::get('/plans', PaymentReturnController::class);

Route::view('/{any?}', 'app')->where('any', '^(?!api).*$');
