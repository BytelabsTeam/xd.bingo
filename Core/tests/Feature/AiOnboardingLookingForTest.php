<?php

namespace Tests\Feature;

use App\Enums\AiOnboardingSessionStatus;
use App\Enums\Gender;
use App\Enums\LookingFor;
use App\Models\AiOnboardingSession;
use App\Models\AiOnboardingStep;
use App\Models\User;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingLookingForCopy;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\OwnTagsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class AiOnboardingLookingForTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class, OwnTagsSeeder::class]);
        AiOnboardingStep::query()->where('key', 'startConversionAfterLocation')->update(['enabled' => false]);
        app(OnboardingStepRegistry::class)->flushCache();
    }

    public function test_looking_for_phase_exposes_options_after_location(): void
    {
        $user = $this->memberReadyForLookingFor();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
        $this->assertSame(OnboardingLookingForCopy::STEP_KEY, $status['conversation_phase'] ?? null);
        $this->assertIsArray($status['looking_for_options'] ?? null);
        $this->assertSame('single', $status['looking_for_options']['selection_mode']);
        $this->assertFalse($status['looking_for_options']['free_text_allowed']);
        $this->assertCount(6, $status['looking_for_options']['options']);
        $ids = array_column($status['looking_for_options']['options'], 'id');
        $this->assertSame(LookingFor::values(), $ids);
        $this->assertNull($status['appearance_selection'] ?? null);
    }

    public function test_selecting_looking_for_persists_and_advances(): void
    {
        $user = $this->memberReadyForLookingFor();
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $response = $this->postJson('/api/ai-onboarding/messages', [
            'looking_for' => LookingFor::LongTerm->value,
        ], ['Accept-Language' => 'fa'])->assertOk()->json();

        $user->refresh();
        $this->assertSame(LookingFor::LongTerm, $user->looking_for);
        $this->assertNotSame(OnboardingLookingForCopy::STEP_KEY, $response['conversation_phase'] ?? null);
        $this->assertNull($response['looking_for_options'] ?? null);
        $this->assertNotContains('looking_for', $response['missing_requirements'] ?? []);

        $userTurns = array_values(array_filter(
            $response['messages'] ?? [],
            static fn ($m) => is_array($m) && ($m['role'] ?? '') === 'user',
        ));
        $lastUser = $userTurns[array_key_last($userTurns)] ?? null;
        $this->assertSame(LookingFor::LongTerm->label('fa'), $lastUser['content'] ?? null);
        $this->assertNotSame('·', $lastUser['content'] ?? null);
    }

    public function test_invalid_looking_for_is_rejected_by_validation(): void
    {
        $user = $this->memberReadyForLookingFor();
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $this->postJson('/api/ai-onboarding/messages', [
            'looking_for' => 'NotARealValue',
        ])->assertStatus(422);
    }

    public function test_message_only_during_looking_for_reasks(): void
    {
        $user = $this->memberReadyForLookingFor();
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $response = $this->postJson('/api/ai-onboarding/messages', [
            'message' => 'هرچی',
        ])->assertOk()->json();

        $user->refresh();
        $this->assertNull($user->looking_for);
        $this->assertSame(OnboardingLookingForCopy::STEP_KEY, $response['conversation_phase'] ?? null);
        $this->assertNotNull($response['looking_for_options'] ?? null);
        $this->assertNotEmpty($response['pending_replies'] ?? []);
    }

    public function test_looking_for_required_to_complete_onboarding(): void
    {
        $user = $this->memberReadyForLookingFor();
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->firstOrFail();
        $session->update([
            'hardcoded_progress' => array_merge(
                AiOnboardingTestSupport::answeredTagBlockProgress(),
                [
                    'self_appearance' => ['answered' => true],
                    'match_preview' => ['answered' => true],
                ],
            ),
            'match_feedback' => ['completed' => true, 'candidates' => [], 'entries' => [], 'current_index' => 0],
            'photo_skipped_at' => now(),
        ]);

        AiOnboardingTestSupport::fulfillRequirements($user);
        $user->update(['looking_for' => null]);

        $this->postJson('/api/ai-onboarding/complete')
            ->assertStatus(422);

        $user->update(['looking_for' => LookingFor::Friendship]);
        // Session may still need looking_for answered in progress — mark answered after selection.
        $session->refresh();
        $progress = $session->hardcoded_progress ?? [];
        $progress[OnboardingLookingForCopy::STEP_KEY] = ['answered' => true, 'answer' => LookingFor::Friendship->value];
        $session->update(['hardcoded_progress' => $progress]);

        // Complete can still fail on other gates; at least looking_for is no longer blocking.
        $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
        $this->assertNotContains('looking_for', $status['missing_requirements'] ?? []);
    }

    public function test_profile_put_updates_looking_for(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'looking_for' => LookingFor::Undecided,
        ]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'looking_for' => LookingFor::Marriage->value,
        ])->assertOk()
            ->assertJsonPath('looking_for', LookingFor::Marriage->value);

        $this->assertSame(LookingFor::Marriage, $user->fresh()->looking_for);
    }

    public function test_public_profile_includes_looking_for(): void
    {
        $viewer = User::factory()->create(['onboarding_completed' => true, 'gender' => Gender::Female]);
        $target = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
            'looking_for' => LookingFor::Casual,
            'profile_hidden' => false,
        ]);
        AiOnboardingTestSupport::seedLocation($target);
        Sanctum::actingAs($viewer);

        $response = $this->getJson('/api/profile/'.$target->id)->assertOk()->json();
        $this->assertSame(LookingFor::Casual->value, $response['looking_for'] ?? null);
    }

    public function test_after_hardcoded_ack_looking_for_opens_in_same_flow(): void
    {
        AiOnboardingTestSupport::enablePostLocationHardcoded();
        $user = $this->memberReadyForLookingFor();
        $user->update(['looking_for' => null]);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        // Start only emits the greeting; the first user turn opens the hardcoded ack.
        $opened = $this->postJson('/api/ai-onboarding/messages', [
            'message' => 'باشه',
        ])->assertOk()->json();
        $this->assertSame('hardcoded:startConversionAfterLocation', $opened['conversation_phase'] ?? null);
        $this->assertSame(['ok'], $opened['quick_replies'] ?? null);

        $next = $this->postJson('/api/ai-onboarding/messages', [
            'message' => 'باشه',
        ])->assertOk()->json();

        $this->assertSame(OnboardingLookingForCopy::STEP_KEY, $next['conversation_phase'] ?? null);
        $this->assertNotNull($next['looking_for_options'] ?? null);
        $this->assertCount(6, $next['looking_for_options']['options'] ?? []);
    }

    private function memberReadyForLookingFor(): User
    {
        $user = User::factory()->create([
            'onboarding_completed' => false,
            'display_name' => 'Test User',
            'gender' => Gender::Other,
            'birth_date' => now()->subYears(24)->toDateString(),
            'looking_for' => null,
        ]);

        $user = AiOnboardingTestSupport::seedLocation($user);
        // seedLocation may set looking_for for legacy helpers — force null for these tests.
        $user->update(['looking_for' => null]);

        return $user->fresh();
    }
}
