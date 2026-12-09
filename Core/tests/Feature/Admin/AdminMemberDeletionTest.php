<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\MemberLike;
use App\Models\MemberProfileView;
use App\Models\Payment;
use App\Models\User;
use App\Services\ReadModels\RedisReadModelStore;
use App\Support\ApiErrorCode;
use App\Support\DeletedAccountLabel;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

class AdminMemberDeletionTest extends AdminTestCase
{
    public function test_delete_member_happy_path(): void
    {
        $admin = $this->actingAsAdmin();
        $member = User::factory()->withPlatform(\App\Enums\Platform::Web, 'member-del')->withWallet()->create([
            'display_name' => 'Delete Me',
            'phone' => '+989121234567',
        ]);

        $this->postJson("/api/admin/members/{$member->id}/delete", [
            'reason' => 'Requested by support',
        ])
            ->assertOk()
            ->assertJsonPath('account_status', AccountStatus::Deleted->value)
            ->assertJsonPath('deletion_reason', 'Requested by support')
            ->assertJsonPath('deleted_by.id', $admin->id);

        $member->refresh();
        $this->assertSame(AccountStatus::Deleted, $member->account_status);
        $this->assertSame('Requested by support', $member->deletion_reason);
        $this->assertSame($admin->id, $member->deleted_by_id);
        $this->assertNotNull($member->deleted_at);
        $this->assertNull($member->phone);
        $this->assertSame(DeletedAccountLabel::displayName(), $member->display_name);
    }

    public function test_delete_requires_reason(): void
    {
        $member = User::factory()->create();
        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/delete", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);
    }

    public function test_cannot_delete_admin_account(): void
    {
        $admin = $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$admin->id}/delete", [
            'reason' => 'Should fail',
        ])->assertUnprocessable();
    }

    public function test_cannot_delete_already_deleted_account(): void
    {
        $member = User::factory()->create([
            'account_status' => AccountStatus::Deleted,
            'deleted_at' => now(),
            'deletion_reason' => 'Already gone',
        ]);

        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/delete", [
            'reason' => 'Again',
        ])->assertUnprocessable();
    }

    public function test_deleted_member_cannot_use_member_api(): void
    {
        $member = User::factory()->create();
        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/delete", [
            'reason' => 'Compliance',
        ])->assertOk();

        Sanctum::actingAs($member->fresh());

        $this->getJson('/api/account/me')
            ->assertForbidden()
            ->assertJsonPath('code', ApiErrorCode::AccountDeleted->value);
    }

    public function test_partner_keeps_inbox_and_sees_deleted_label(): void
    {
        $deleted = User::factory()->create(['display_name' => 'Gone User']);
        $partner = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $deleted->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        MemberChatInbox::query()->create([
            'user_id' => $partner->id,
            'session_id' => $session->id,
            'product_line' => ChatProductLine::DirectChat,
            'last_message_at' => now(),
            'partner_user_id' => $deleted->id,
            'partner_display_name' => $deleted->display_name,
            'partner_visibility' => ProfileVisibility::Revealed,
            'unread_count' => 0,
            'is_active' => true,
        ]);

        $this->actingAsAdmin();
        $this->postJson("/api/admin/members/{$deleted->id}/delete", [
            'reason' => 'User request',
        ])->assertOk();

        $this->assertDatabaseMissing('member_chat_inbox', [
            'user_id' => $deleted->id,
        ]);

        $this->assertDatabaseHas('member_chat_inbox', [
            'user_id' => $partner->id,
            'session_id' => $session->id,
            'partner_user_id' => $deleted->id,
            'partner_display_name' => DeletedAccountLabel::displayName(),
        ]);
    }

    public function test_partner_cannot_send_to_deleted_account(): void
    {
        $deleted = User::factory()->create();
        $partner = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $deleted->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        $this->actingAsAdmin();
        $this->postJson("/api/admin/members/{$deleted->id}/delete", [
            'reason' => 'Abuse',
        ])->assertOk();

        Sanctum::actingAs($partner);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello?',
            'client_message_id' => (string) Str::uuid(),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ChatPartnerDeleted->value);
    }

    public function test_partner_can_still_read_chat_history(): void
    {
        $deleted = User::factory()->create();
        $partner = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $deleted->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $deleted->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Old message',
            'created_at' => now(),
        ]);

        $this->actingAsAdmin();
        $this->postJson("/api/admin/members/{$deleted->id}/delete", [
            'reason' => 'Cleanup',
        ])->assertOk();

        Sanctum::actingAs($partner);

        $this->getJson("/api/chat/messages?session_id={$session->id}")
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Old message');
    }

    public function test_financial_records_are_preserved(): void
    {
        $member = User::factory()->withWallet()->create();
        // wallet removed

        Payment::query()->create([
            'user_id' => $member->id,
            'gateway' => PaymentGateway::Mock,
            'gateway_invoice_id' => 'inv-1',
            'status' => PaymentStatus::Paid,
            'amount_irr' => 100000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsAdmin();
        $this->postJson("/api/admin/members/{$member->id}/delete", [
            'reason' => 'Retention test',
        ])->assertOk();

        $this->assertDatabaseHas('payments', ['user_id' => $member->id]);
    }

    public function test_redis_recent_session_is_cleared(): void
    {
        $member = User::factory()->create();
        $readModels = app(RedisReadModelStore::class);
        $readModels->setRecentSessionId($member->id, 99);

        $this->actingAsAdmin();
        $this->postJson("/api/admin/members/{$member->id}/delete", [
            'reason' => 'Redis purge',
        ])->assertOk();

        $this->assertNull($readModels->getRecentSessionId($member->id));
    }

    public function test_delete_removes_likes_views_and_cancels_pending_chat_requests(): void
    {
        $deleted = User::factory()->create();
        $counterparty = User::factory()->create();

        MemberLike::query()->create([
            'liker_id' => $deleted->id,
            'liked_id' => $counterparty->id,
        ]);
        MemberProfileView::query()->create([
            'viewer_id' => $deleted->id,
            'viewed_id' => $counterparty->id,
            'last_viewed_at' => now(),
        ]);

        $request = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Ended,
            'initiator_id' => $deleted->id,
            'recipient_id' => $counterparty->id,
            'member_one_id' => $counterparty->id,
            'member_two_id' => $deleted->id,
            'request_status' => ChatRequestStatus::Pending,
            'request_expires_at' => now()->addDay(),
        ]);

        $this->actingAsAdmin();
        $this->postJson("/api/admin/members/{$deleted->id}/delete", [
            'reason' => 'Hide from social lists',
        ])->assertOk();

        $this->assertDatabaseMissing('member_likes', [
            'liker_id' => $deleted->id,
            'liked_id' => $counterparty->id,
        ]);
        $this->assertDatabaseMissing('member_profile_views', [
            'viewer_id' => $deleted->id,
            'viewed_id' => $counterparty->id,
        ]);
        $this->assertDatabaseHas('chat_sessions', [
            'id' => $request->id,
            'request_status' => ChatRequestStatus::Cancelled->value,
        ]);
    }
}
