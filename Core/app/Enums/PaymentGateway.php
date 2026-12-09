<?php

namespace App\Enums;

enum PaymentGateway: string
{
    case Blupay = 'Blupay';
    // Local-only simulator used when no third-party sandbox is available.
    case Mock = 'Mock';
    // Reserved for future implementation — not wired yet.
    case Zibal = 'Zibal';
}
