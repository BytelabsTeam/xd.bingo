<?php

namespace Tests\Unit\Discovery;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Enums\DiscoveryListSlot;
use App\Enums\Gender;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Discovery\DiscoveryService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Unit coverage for the Discovery request-load fairness algorithm:
 * members with the fewest received direct requests surface first,
 * members at/over the saturation threshold drop to the bottom.
 */
class DiscoveryFairnessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    private function candidate(int $receivedRequests, ChatRequestStatus $status = ChatRequestStatus::Pending): User
    {
        $candidate = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => null,
        ]);
        $candidate->profilePhotos()->create([
            'storage_path' => 'profile-photos/discovery-'.$candidate->id.'.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);

        for ($i = 0; $i < $receivedRequests; $i++) {
            // Senders share the viewer's gender so they never appear as candidates.
            $sender = User::factory()->create([
                'onboarding_completed' => true,
                'account_status' => AccountStatus::Active,
                'gender' => Gender::Male,
            ]);

            ChatSession::query()->create([
                'product_line' => ChatProductLine::DirectRequest,
                'status' => ChatSessionStatus::Ended,
                'initiator_id' => $sender->id,
                'recipient_id' => $candidate->id,
                'member_one_id' => $candidate->id,
                'member_two_id' => $sender->id,
                'request_status' => $status,
                'request_expires_at' => now()->addHours(48),
            ]);
        }

        return $candidate;
    }

    /** @return array<int, array{id: int, slot_type: string, is_active_now: bool}> */
    private function buildListFor(User $viewer): array
    {
        $page = app(DiscoveryService::class)->getListPage($viewer, 1);

        // Serialize the same way the controller does (response()->json($resource)),
        // which yields the unwrapped payload with nested cards fully resolved.
        return json_decode(response()->json($page)->getContent(), true)['items'];
    }

    public function test_newcomer_ranks_above_saturated(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $saturated = $this->candidate(3);
        $newcomer = $this->candidate(0);

        $items = $this->buildListFor($viewer);
        $ids = array_column($items, 'id');
        $slotById = collect($items)->keyBy('id');

        $this->assertLessThan(
            array_search($saturated->id, $ids, true),
            array_search($newcomer->id, $ids, true),
            'Newcomer with zero received requests must rank above a saturated member.',
        );

        $this->assertSame(DiscoveryListSlot::Newcomer->value, $slotById[$newcomer->id]['slot_type']);
        $this->assertContains($slotById[$saturated->id]['slot_type'], [
            DiscoveryListSlot::Organic->value,
            DiscoveryListSlot::ActiveNow->value,
        ]);
    }

    public function test_accepted_requests_count_toward_saturation(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $saturatedByAccepted = $this->candidate(3, ChatRequestStatus::Accepted);
        $newcomer = $this->candidate(0);

        $items = $this->buildListFor($viewer);
        $slotById = collect($items)->keyBy('id');
        $ids = array_column($items, 'id');

        $this->assertContains($slotById[$saturatedByAccepted->id]['slot_type'], [
            DiscoveryListSlot::Organic->value,
            DiscoveryListSlot::ActiveNow->value,
        ]);
        $this->assertLessThan(
            array_search($saturatedByAccepted->id, $ids, true),
            array_search($newcomer->id, $ids, true),
        );
    }

    public function test_rejected_and_expired_requests_do_not_count(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        // Received requests are all rejected/expired -> still a Newcomer.
        $candidate = $this->candidate(2, ChatRequestStatus::Rejected);
        $this->candidate(1, ChatRequestStatus::Expired); // noise on another member

        $items = $this->buildListFor($viewer);
        $slotById = collect($items)->keyBy('id');

        $this->assertSame(DiscoveryListSlot::Newcomer->value, $slotById[$candidate->id]['slot_type']);
    }
}
