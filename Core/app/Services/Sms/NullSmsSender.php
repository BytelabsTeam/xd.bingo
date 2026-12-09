<?php

namespace App\Services\Sms;

use App\Contracts\Sms\SmsSenderInterface;

class NullSmsSender implements SmsSenderInterface
{
    public function sendOtp(string $phone, string $code): void
    {
        // Production SMS integration will be added later.
    }
}
