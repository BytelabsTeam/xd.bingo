<?php

namespace App\Services\Sms;

use App\Contracts\Sms\SmsSenderInterface;
use Illuminate\Support\Facades\Log;

class LogSmsSender implements SmsSenderInterface
{
    public function sendOtp(string $phone, string $code): void
    {
        Log::info('Phone OTP (local mock)', [
            'phone' => $phone,
            'code' => $code,
        ]);
    }
}
