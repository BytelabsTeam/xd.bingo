<?php

namespace Tests\Feature\ChatRequest;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\DTO\DirectRequest\SendDirectRequestData;
use App\Exceptions\BusinessRuleException;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\DirectRequest\DirectRequestService;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlanTestHelpers;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DirectRequestFlowTest extends TestCase
{
    use RefreshDatabase;
    use PlanTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowPlanFeature(
            PlanFeatureKey::DirectMessage,
            PlanAccess::Quota,
            50,
            PlanQuotaPeriod::DiscoveryPeriod,
        );
        $this->seed(ProductSettingsSeeder::class);
    }

    private ?User $admin = null;

    private function actingAsAdmin(): User
    {
        if ($this->admin === null) {
            $this->admin = User::factory()->create([
                'email' => 'admin-chat-request@test.local',
                'password' => Hash::make('secret'),
                'is_admin' => true,
                'account_status' => AccountStatus::Active,
            ]);
        }

        Sanctum::actingAs($this->admin);

        return $this->admin;
    }

    private function setChatRequestLimits(int $maxPending, ?int $ttlHours = null): void
    {
        $this->actingAsAdmin();

        $payload = ['direct_request_max_pending_outgoing' => $maxPending];
        if ($ttlHours !== null) {
            $payload['direct_request_ttl_hours'] = $ttlHours;
        }

        $this->putJson('/api/admin/settings', ['chat' => $payload])->assertOk();
    }

    public function test_send_accept_creates_active_session(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();

        Sanctum::actingAs($sender);

        $create = $this->postJson('/api/chat-requests', [
            'target_user_id' => $recipient->id,
        ])->assertCreated();

        $requestId = $create->json('id');

        Sanctum::actingAs($recipient);

        $accept = $this->postJson("/api/chat-requests/{$requestId}/accept")
            ->assertOk()
            ->assertJsonPath('status', ChatRequestStatus::Accepted->value);

        $chatSessionId = $accept->json('chat_session_id');
        $this->assertNotNull($chatSessionId);

        $dmSession = ChatSession::query()->findOrFail($chatSessionId);
        $this->assertSame(ChatProductLine::DirectChat, $dmSession->product_line);
        $this->assertSame(ChatSessionStatus::Active, $dmSession->status);

        $requestRow = ChatSession::query()->findOrFail($requestId);
        $this->assertSame(ChatRequestStatus::Accepted, $requestRow->request_status);
        $this->assertSame(ChatProductLine::DirectRequest, $requestRow->product_line);
    }

    public function test_pending_lists_active_requests_only(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $other = User::factory()->create();

        $pendingIncoming = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Ended,
            'initiator_id' => $other->id,
            'recipient_id' => $recipient->id,
            'member_one_id' => $recipient->id,
            'member_two_id' => $other->id,
            'request_status' => ChatRequestStatus::Pending,
            'request_expires_at' => now()->addDay(),
        ]);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Ended,
            'initiator_id' => $other->id,
            'recipient_id' => $recipient->id,
            'member_one_id' => $recipient->id,
            'member_two_id' => $other->id,
            'request_status' => ChatRequestStatus::Rejected,
            'request_expires_at' => now()->addDay(),
        ]);

        $pendingOutgoing = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Ended,
            'initiator_id' => $sender->id,
            'recipient_id' => $other->id,
            'member_one_id' => $other->id,
            'member_two_id' => $sender->id,
            'request_status' => ChatRequestStatus::Waiting,
            'request_expires_at' => now()->addDay(),
        ]);

        Sanctum::actingAs($recipient);

        $this->getJson('/api/chat-requests/pending')
            ->assertOk()
            ->assertJsonPath('limits.max_outgoing_pending', 3)
            ->assertJsonPath('limits.outgoing_pending_count', 0)
            ->assertJsonPath('limits.can_send', true)
            ->assertJsonCount(1, 'incoming')
            ->assertJsonPath('incoming.0.id', $pendingIncoming->id);

        Sanctum::actingAs($sender);

        $this->getJson('/api/chat-requests/pending')
            ->assertOk()
            ->assertJsonPath('limits.outgoing_pending_count', 1)
            ->assertJsonPath('limits.can_send', true)
            ->assertJsonCount(1, 'outgoing')
            ->assertJsonPath('outgoing.0.id', $pendingOutgoing->id);
    }

    public function test_send_rejects_fourth_pending_outgoing(): void
    {
        $sender = User::factory()->create();
        $targets = User::factory()->count(4)->create();

        Sanctum::actingAs($sender);

        foreach ($targets->take(3) as $target) {
            $this->postJson('/api/chat-requests', [
                'target_user_id' => $target->id,
            ])->assertCreated();
        }

        $this->postJson('/api/chat-requests', [
            'target_user_id' => $targets->last()->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'chat_request.pending_limit')
            ->assertJsonPath('params.max', 3);

        $this->getJson('/api/chat-requests/pending')
            ->assertOk()
            ->assertJsonPath('limits.outgoing_pending_count', 3)
            ->assertJsonPath('limits.can_send', false);
    }

    public function test_cancel_frees_pending_slot(): void
    {
        $sender = User::factory()->create();
        $targets = User::factory()->count(4)->create();

        Sanctum::actingAs($sender);

        $firstId = null;
        foreach ($targets->take(3) as $target) {
            $response = $this->postJson('/api/chat-requests', [
                'target_user_id' => $target->id,
            ])->assertCreated();

            $firstId ??= $response->json('id');
        }

        $this->postJson("/api/chat-requests/{$firstId}/cancel")->assertOk();

        $this->postJson('/api/chat-requests', [
            'target_user_id' => $targets->last()->id,
        ])->assertCreated();

        $this->getJson('/api/chat-requests/pending')
            ->assertOk()
            ->assertJsonPath('limits.outgoing_pending_count', 3)
            ->assertJsonPath('limits.can_send', false);
    }

    public function test_send_respects_admin_configured_max_pending(): void
    {
        $this->setChatRequestLimits(2);

        $sender = User::factory()->create();
        $targets = User::factory()->count(3)->create();

        Sanctum::actingAs($sender);

        foreach ($targets->take(2) as $target) {
            $this->postJson('/api/chat-requests', [
                'target_user_id' => $target->id,
            ])->assertCreated();
        }

        $this->postJson('/api/chat-requests', [
            'target_user_id' => $targets->last()->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'chat_request.pending_limit')
            ->assertJsonPath('params.max', 2);

        $this->getJson('/api/chat-requests/pending')
            ->assertOk()
            ->assertJsonPath('limits.max_outgoing_pending', 2)
            ->assertJsonPath('limits.outgoing_pending_count', 2)
            ->assertJsonPath('limits.can_send', false);
    }

    public function test_pending_limits_reflect_admin_configured_max(): void
    {
        $this->setChatRequestLimits(5);

        $member = User::factory()->create();
        Sanctum::actingAs($member);

        $this->getJson('/api/chat-requests/pending')
            ->assertOk()
            ->assertJsonPath('limits.max_outgoing_pending', 5)
            ->assertJsonPath('limits.outgoing_pending_count', 0)
            ->assertJsonPath('limits.can_send', true);
    }

    public function test_send_applies_admin_configured_ttl(): void
    {
        $this->setChatRequestLimits(3, 24);

        $sender = User::factory()->create();
        $recipient = User::factory()->create();

        Sanctum::actingAs($sender);

        $frozen = now();
        $this->travelTo($frozen);

        $response = $this->postJson('/api/chat-requests', [
            'target_user_id' => $recipient->id,
        ])->assertCreated();

        $session = ChatSession::query()->findOrFail($response->json('id'));
        $this->assertEqualsWithDelta(
            $frozen->copy()->addHours(24)->timestamp,
            $session->request_expires_at->timestamp,
            2,
        );

        $this->travelBack();
    }

    public function test_increasing_admin_max_allows_additional_sends(): void
    {
        $this->setChatRequestLimits(2);

        $sender = User::factory()->create();
        $targets = User::factory()->count(3)->create();

        Sanctum::actingAs($sender);

        foreach ($targets->take(2) as $target) {
            $this->postJson('/api/chat-requests', [
                'target_user_id' => $target->id,
            ])->assertCreated();
        }

        $this->postJson('/api/chat-requests', [
            'target_user_id' => $targets->last()->id,
        ])->assertUnprocessable();

        $this->setChatRequestLimits(3);

        Sanctum::actingAs($sender);

        $this->postJson('/api/chat-requests', [
            'target_user_id' => $targets->last()->id,
        ])->assertCreated();

        $this->getJson('/api/chat-requests/pending')
            ->assertOk()
            ->assertJsonPath('limits.max_outgoing_pending', 3)
            ->assertJsonPath('limits.outgoing_pending_count', 3)
            ->assertJsonPath('limits.can_send', false);
    }

    public function test_self_request_is_rejected_and_creates_no_session(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/chat-requests', [
            'target_user_id' => $user->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ChatRequestSelf->value);

        $this->assertSame(
            0,
            ChatSession::query()
                ->directRequests()
                ->where('initiator_id', $user->id)
                ->where('recipient_id', $user->id)
                ->count(),
        );
    }

    public function test_self_request_rejected_when_sender_id_is_string(): void
    {
        $user = User::factory()->create();
        $numericId = (int) $user->getKey();
        $user->setKeyType('string');
        $user->setRawAttributes(array_merge($user->getAttributes(), [
            'id' => (string) $numericId,
        ]), true);
        $this->assertSame((string) $numericId, $user->id);

        $service = app(DirectRequestService::class);

        try {
            $service->send($user, new SendDirectRequestData($numericId));
            $this->fail('Expected BusinessRuleException for self chat request.');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::ChatRequestSelf->value, $e->errorCode);
        }

        $this->assertSame(
            0,
            ChatSession::query()
                ->directRequests()
                ->whereColumn('initiator_id', 'recipient_id')
                ->where('initiator_id', $numericId)
                ->count(),
        );
    }
}
