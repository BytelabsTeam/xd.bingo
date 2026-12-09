<?php

namespace Tests\Unit;

use App\Enums\PaymentStatus;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentStatusTest extends TestCase
{
    #[Test]
    public function pending_is_the_only_non_terminal_status(): void
    {
        $this->assertFalse(PaymentStatus::Pending->isTerminal());

        foreach ([PaymentStatus::Paid, PaymentStatus::Failed, PaymentStatus::Expired, PaymentStatus::Canceled] as $status) {
            $this->assertTrue($status->isTerminal(), "{$status->value} should be terminal");
        }
    }

    #[Test]
    public function only_paid_is_paid(): void
    {
        $this->assertTrue(PaymentStatus::Paid->isPaid());

        foreach ([PaymentStatus::Pending, PaymentStatus::Failed, PaymentStatus::Expired, PaymentStatus::Canceled] as $status) {
            $this->assertFalse($status->isPaid());
        }
    }

    #[Test]
    public function from_raw_resolves_known_values(): void
    {
        $this->assertSame(PaymentStatus::Paid, PaymentStatus::fromRaw('Paid'));
        $this->assertSame(PaymentStatus::Canceled, PaymentStatus::fromRaw('Canceled'));
    }

    #[Test]
    public function from_raw_falls_back_to_pending_for_unknown_or_null(): void
    {
        $this->assertSame(PaymentStatus::Pending, PaymentStatus::fromRaw('nope'));
        $this->assertSame(PaymentStatus::Pending, PaymentStatus::fromRaw(null));
        $this->assertSame(PaymentStatus::Pending, PaymentStatus::fromRaw(''));
    }
}
