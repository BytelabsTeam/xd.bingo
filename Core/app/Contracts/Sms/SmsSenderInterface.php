<?php

namespace App\Contracts\Sms;

interface SmsSenderInterface
{
    public function sendOtp(string $phone, string $code): void;
}
