<?php

namespace Tests\Feature\Performance;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\OnlineStatusVisibility;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Account\AccountMeResponseCache;
use App\Services\DirectRequest\DirectRequestIncomingCache;
use App\Services\Profile\ProfileResponseCache;
use App\Services\Settings\SettingsResponseCache;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EndpointCacheBehaviorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();
    }

    public function test_account_me_cache_is_invalidated_after_profile_update(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'display_name' => 'Before',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/account/me')->assertOk();
        $this->assertNotNull(app(AccountMeResponseCache::class)->get($user->id));

        $this->putJson('/api/profile', ['display_name' => 'After'])->assertOk();

        $this->assertNull(app(AccountMeResponseCache::class)->get($user->id));

        $this->getJson('/api/account/me')
            ->assertOk()
            ->assertJsonPath('display_name', 'After');
    }

    public function test_settings_cache_is_invalidated_after_update(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/settings')->assertOk();
        $this->assertNotNull(app(SettingsResponseCache::class)->get($user->id));

        $this->putJson('/api/settings', [
            'preferences' => [
                'online_status_visibility' => OnlineStatusVisibility::Nobody->value,
            ],
        ])->assertOk();

        $this->assertNull(app(SettingsResponseCache::class)->get($user->id));

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('preferences.online_status_visibility', OnlineStatusVisibility::Nobody->value);
    }

    public function test_profile_cache_is_invalidated_after_update(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'bio' => 'Before',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/profile')->assertOk();
        $this->assertNotNull(app(ProfileResponseCache::class)->getOwn($user->id));

        $this->putJson('/api/profile', ['bio' => 'After'])->assertOk();

        $cached = app(ProfileResponseCache::class)->getOwn($user->id);
        $this->assertNotNull($cached);
        $this->assertSame('After', $cached['bio'] ?? null);

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('bio', 'After');
    }

    public function test_incoming_requests_default_excludes_accepted_and_uses_cache(): void
    {
        $recipient = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $pendingSender = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);
        $acceptedSender = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $this->createDirectRequest($pendingSender, $recipient, ChatRequestStatus::Pending);
        $this->createDirectRequest($acceptedSender, $recipient, ChatRequestStatus::Accepted);

        Sanctum::actingAs($recipient);

        $response = $this->getJson('/api/chat-requests/incoming')->assertOk();
        $ids = collect($response->json('data'))->pluck('initiator_id')->all();

        $this->assertContains($pendingSender->id, $ids);
        $this->assertNotContains($acceptedSender->id, $ids);
        $this->assertNotNull(app(DirectRequestIncomingCache::class)->get($recipient->id));
    }

    public function test_incoming_requests_include_accepted_bypasses_cache(): void
    {
        $recipient = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $acceptedSender = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $this->createDirectRequest($acceptedSender, $recipient, ChatRequestStatus::Accepted);

        Sanctum::actingAs($recipient);

        $this->getJson('/api/chat-requests/incoming')->assertOk();
        $cached = app(DirectRequestIncomingCache::class)->get($recipient->id);
        $this->assertNotNull($cached);

        $withAccepted = $this->getJson('/api/chat-requests/incoming?include_accepted=1')->assertOk();
        $ids = collect($withAccepted->json('data'))->pluck('initiator_id')->all();

        $this->assertContains($acceptedSender->id, $ids);
    }

    public function test_incoming_requests_cache_invalidated_when_new_request_arrives(): void
    {
        $recipient = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $firstSender = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);
        $secondSender = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);

        $this->createDirectRequest($firstSender, $recipient, ChatRequestStatus::Pending);

        Sanctum::actingAs($recipient);
        $this->getJson('/api/chat-requests/incoming')->assertOk();
        $this->assertNotNull(app(DirectRequestIncomingCache::class)->get($recipient->id));

        Sanctum::actingAs($secondSender);
        $this->postJson('/api/chat-requests', [
            'target_user_id' => $recipient->id,
        ])->assertCreated();

        Sanctum::actingAs($recipient);
        $this->assertNull(app(DirectRequestIncomingCache::class)->get($recipient->id));

        $ids = collect($this->getJson('/api/chat-requests/incoming')->assertOk()->json('data'))
            ->pluck('initiator_id')
            ->all();

        $this->assertContains($firstSender->id, $ids);
        $this->assertContains($secondSender->id, $ids);
    }

    private function createDirectRequest(User $initiator, User $recipient, ChatRequestStatus $status): ChatSession
    {
        return ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Active,
            'initiator_id' => $initiator->id,
            'recipient_id' => $recipient->id,
            'member_one_id' => $recipient->id,
            'member_two_id' => $initiator->id,
            'request_status' => $status,
            'request_expires_at' => now()->addHours(48),
        ]);
    }
}
