<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\User;
use Tests\Concerns\PlanTestHelpers;

class AdminPaymentConfirmTest extends AdminTestCase
{
    use PlanTestHelpers;

    public function test_admin_can_list_and_mark_member_payment_paid(): void
    {
        $member = User::factory()->create([
            'is_admin' => false,
            'display_name' => 'Buyer',
        ]);
        $price = $this->planPrice();

        $payment = Payment::query()->create([
            'user_id' => $member->id,
            'plan_price_id' => $price->id,
            'gateway' => PaymentGateway::Mock,
            'status' => PaymentStatus::Failed,
            'base_amount_irr' => 390000,
            'discount_amount_irr' => 0,
            'amount_irr' => 390000,
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/economy/members/{$member->id}/payments?status[]=Failed")
            ->assertOk()
            ->assertJsonPath('data.0.id', $payment->id)
            ->assertJsonPath('data.0.status', 'Failed');

        $this->postJson("/api/admin/economy/payments/{$payment->id}/mark-paid")
            ->assertOk()
            ->assertJsonPath('data.status', 'Paid');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Paid->value,
        ]);
        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $member->id,
            'status' => SubscriptionStatus::Active->value,
        ]);
    }
}
