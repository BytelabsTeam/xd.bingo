<?php

namespace Tests\Feature;

use App\Enums\AiOnboardingSessionKind;
use App\Enums\AiOnboardingSessionStatus;
use App\Enums\AiOnboardingStepKind;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\AiOnboardingSession;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserProfilePhoto;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Admin\AdminTestCase;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class AiOnboardingTagRestartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class]);
        Storage::fake('public');
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();
    }

    public function test_restart_clears_onboarding_tags_and_keeps_photo_analysis(): void
    {
        $user = $this->completedUserWithTags();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/restart', [], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('session_kind', AiOnboardingSessionKind::TagRestart->value)
            ->assertJsonPath('onboarding_completed', false)
            ->assertJsonPath('photo_step_active', false)
            ->assertJsonPath('tag_restart_available', false);

        $user->refresh();
        $this->assertFalse($user->onboarding_completed);
        $this->assertNotNull($user->onboarding_tag_restart_used_at);

        $this->assertSame(1, $user->tags()->wherePivot('source', TagSource::PhotoAnalysis->value)->count());
        $this->assertSame(0, $user->tags()->wherePivot('source', TagSource::AiOnboarding->value)->count());
        $this->assertSame(0, $user->tags()->wherePivot('source', TagSource::BehaviorSynthesis->value)->count());
    }

    public function test_restart_snapshot_excludes_base_data_location_and_photo(): void
    {
        $user = $this->completedUserWithTags();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/restart')->assertOk();

        $session = AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->where('status', AiOnboardingSessionStatus::InProgress)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(AiOnboardingSessionKind::TagRestart, $session->kind);

        $this->assertNull($session->steps_snapshot);
        $steps = app(\App\Services\Ai\Onboarding\OnboardingStepRegistry::class)->resolveStepsFor($session);
        $kinds = array_column($steps, 'kind');
        $this->assertNotContains(AiOnboardingStepKind::BaseDataDisplayName->value, $kinds);
        $this->assertNotContains(AiOnboardingStepKind::BaseDataGender->value, $kinds);
        $this->assertNotContains(AiOnboardingStepKind::BaseDataBirthDate->value, $kinds);
        $this->assertNotContains(AiOnboardingStepKind::Location->value, $kinds);
        $this->assertNotContains(AiOnboardingStepKind::LookingFor->value, $kinds);
        $this->assertNotContains(AiOnboardingStepKind::Photo->value, $kinds);
        $this->assertContains(AiOnboardingStepKind::MatchPreview->value, $kinds);
    }

    public function test_second_self_serve_restart_is_blocked(): void
    {
        $user = $this->completedUserWithTags();
        $user->update(['onboarding_tag_restart_used_at' => now()]);
        Sanctum::actingAs($user->fresh());

        $this->postJson('/api/ai-onboarding/restart')
            ->assertStatus(422)
            ->assertJsonPath('code', 'onboarding.tag_restart_not_available');
    }

    public function test_restart_requires_initial_onboarding_completed(): void
    {
        $user = User::factory()->create(['onboarding_completed' => false]);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/restart')
            ->assertStatus(422)
            ->assertJsonPath('code', 'onboarding.tag_restart_not_completed');
    }

    public function test_photo_endpoints_blocked_during_tag_restart_session(): void
    {
        $user = $this->completedUserWithTags();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/restart')->assertOk();

        Sanctum::actingAs($user->fresh());

        $photo = $user->profilePhotos()->where('is_primary', true)->firstOrFail();

        $this->deleteJson("/api/ai-onboarding/photos/{$photo->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'onboarding.photo_not_active');
    }

    public function test_account_me_exposes_tag_restart_fields(): void
    {
        $user = $this->completedUserWithTags();
        Sanctum::actingAs($user);

        $this->getJson('/api/account/me')
            ->assertOk()
            ->assertJsonPath('onboarding_tag_restart_available', true)
            ->assertJsonPath('onboarding_tag_restart_used_at', null);

        $this->postJson('/api/ai-onboarding/restart')->assertOk();

        Sanctum::actingAs($user->fresh());

        $this->getJson('/api/account/me')
            ->assertOk()
            ->assertJsonPath('onboarding_tag_restart_available', false)
            ->assertJsonPath('onboarding_tag_restart_used_at', fn ($value) => $value !== null);
    }

    private function completedUserWithTags(): User
    {
        $user = User::factory()->create([
            'display_name' => 'Test User',
            'onboarding_completed' => true,
        ]);
        $user = AiOnboardingTestSupport::seedLocation($user);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);

        $appearanceTag = Tag::query()->firstOrCreate(
            ['name_normalized' => 'appearance-photo', 'type' => TagType::Appearance],
            ['name' => 'Appearance Photo'],
        );
        $user->tags()->syncWithoutDetaching([
            $appearanceTag->id => [
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => TagSource::PhotoAnalysis->value,
            ],
        ]);

        if (! $user->profilePhotos()->where('is_primary', true)->exists()) {
            UserProfilePhoto::query()->create([
                'user_id' => $user->id,
                'storage_path' => 'profile-photos/test.jpg',
                'sort_order' => 0,
                'is_primary' => true,
                'face_detected' => true,
            ]);
        }

        return $user->fresh(['tags']);
    }
}
