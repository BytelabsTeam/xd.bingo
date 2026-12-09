<?php

namespace Tests\Feature;

use App\Enums\AiOnboardingSessionStatus;
use App\Enums\Gender;
use App\Enums\ProductSettingKey;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Enums\TagSource;
use App\Models\AiOnboardingSession;
use App\Models\AiOnboardingStep;
use App\Models\Tag;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class AiOnboardingCustomizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        $this->seed(AiOnboardingStepsSeeder::class);
        Storage::fake('public');
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();
    }

    public function test_session_starts_with_null_snapshot_and_uses_merged_flow(): void
    {
        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertNull($session->steps_snapshot);
        $keys = array_column(app(OnboardingStepRegistry::class)->resolveStepsFor($session), 'key');
        $this->assertContains('photo', $keys);
        $this->assertContains('confirm', $keys);
    }

    public function test_legacy_snapshot_session_keeps_photo_after_admin_disables_step(): void
    {
        $user = User::factory()->create(['display_name' => 'علی']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $legacy = app(OnboardingStepRegistry::class)->mergedSteps();
        $session->update(['steps_snapshot' => $legacy]);

        // Admin disables the photo step after the user already started.
        AiOnboardingStep::query()->where('key', 'photo')->update(['enabled' => false]);
        app(OnboardingStepRegistry::class)->flushCache();

        $session->refresh();
        $keysInSnapshot = collect($session->steps_snapshot)->pluck('key')->all();
        $this->assertContains('photo', $keysInSnapshot);
        $resolved = app(OnboardingStepRegistry::class)->resolveStepsFor($session);
        $this->assertContains('photo', array_column($resolved, 'key'));
    }

    public function test_new_session_after_disable_omits_step_from_merged_flow(): void
    {
        AiOnboardingStep::query()->where('key', 'photo')->update(['enabled' => false]);
        app(OnboardingStepRegistry::class)->flushCache();

        $user = User::factory()->create(['display_name' => 'مینا']);
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertNull($session->steps_snapshot);
        $keys = array_column(app(OnboardingStepRegistry::class)->resolveStepsFor($session), 'key');

        $this->assertNotContains('photo', $keys);
        $this->assertSame(AiOnboardingSessionStatus::InProgress, $session->status);
    }

    public function test_prompt_copy_pulls_admin_override_for_base_data(): void
    {
        // Activate display_name + gender as required questions for the flow to reach them.
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingFixedQuestions->value => ['display_name', 'gender', 'province_id', 'city_id'],
        ]);

        AiOnboardingStep::query()->where('key', 'base_data_gender')->update([
            'prompts' => [
                'ask' => [
                    'fa' => 'سفارشی: جنسیتت چیه؟',
                    'en' => 'Custom: what is your gender?',
                ],
                'error' => [
                    'fa' => 'سفارشی: متوجه نشدم',
                    'en' => 'Custom: did not get it',
                ],
            ],
        ]);
        app(OnboardingStepRegistry::class)->flushCache();

        $user = User::factory()->create(['gender' => null, 'display_name' => null, 'birth_date' => null]);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start', [], ['Accept-Language' => 'fa'])->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'Test User'], ['Accept-Language' => 'fa'])->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $lastAssistant = collect($session->messages)->reverse()->firstWhere('role', 'assistant');
        $this->assertStringContainsString('سفارشی: جنسیتت چیه؟', $lastAssistant['content']);
    }

    public function test_status_reports_photo_step_inactive_when_disabled(): void
    {
        AiOnboardingStep::query()->where('key', 'photo')->update(['enabled' => false]);
        app(OnboardingStepRegistry::class)->flushCache();

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->getJson('/api/ai-onboarding/status')
            ->assertOk()
            ->assertJsonPath('photo_step_active', false);
    }

    public function test_photo_requirement_inactive_when_photo_step_disabled_in_snapshot(): void
    {
        AiOnboardingStep::query()->where('key', 'photo')->update(['enabled' => false]);
        app(OnboardingStepRegistry::class)->flushCache();

        $user = User::factory()->create(['display_name' => 'مینا']);
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $requirements = app(AiOnboardingRequirementsService::class);
        $this->assertFalse($requirements->photoRequirementActive($session));
    }

    public function test_skip_photo_always_not_skippable(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoSkippable->value => true,
        ]);

        $user = User::factory()->create(['display_name' => 'رضا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->getJson('/api/ai-onboarding/status')
            ->assertOk()
            ->assertJsonPath('photo_skippable', false);

        $this->postJson('/api/ai-onboarding/photos/skip')
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::OnboardingPhotoNotSkippable->value);
    }

    public function test_photo_analysis_disabled_accepts_photo_without_face_gate(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => false,
        ]);

        $user = User::factory()->create(['display_name' => 'رضا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        // A filename that would normally be rejected for "no face" is accepted as-is when analysis is off.
        $response = $this->postJson('/api/ai-onboarding/photos', [
            'photo' => UploadedFile::fake()->image('no_face.jpg'),
            'is_primary' => true,
        ])->assertOk()
            ->assertJsonPath('photos.0.is_primary', true)
            ->assertJsonPath('photos.0.analysis_pending', false)
            ->json();

        $this->assertNotEmpty($response['photos'] ?? []);
        $this->assertSame([], $response['rejected'] ?? null);
        $this->assertNull($response['photos'][0]['face_detected']);
    }

    public function test_photo_analysis_disabled_primary_photo_requirement_met_without_face(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => false,
        ]);

        $user = User::factory()->create(['display_name' => 'رضا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/photos', [
            'photo' => UploadedFile::fake()->image('no_face.jpg'),
            'is_primary' => true,
        ])->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);
        $missing = app(AiOnboardingRequirementsService::class)->computeMissingRequirements($user, $session);

        $this->assertNotContains('profile_photo', $missing);
        $this->assertNotContains('primary_photo', $missing);
        $this->assertNotContains('primary_photo_face', $missing);
        $this->assertNotContains('primary_photo_analysis', $missing);
    }

    public function test_photo_analysis_disabled_does_not_require_face_detector(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => false,
        ]);

        $user = User::factory()->create(['display_name' => 'رضا']);

        $photo = app(\App\Services\Profile\ProfilePhotoService::class)
            ->upload($user, UploadedFile::fake()->image('no_face.jpg'), setPrimary: true);

        $this->assertNull($photo->face_detected);
        $this->assertFalse((bool) $user->fresh()->has_face_in_profile);
    }

    public function test_end_drain_completes_inline_without_confirm_wrap_up_during_drain(): void
    {
        $user = User::factory()->create(['display_name' => 'سارا']);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);

        $requirements = app(AiOnboardingRequirementsService::class);
        $this->assertSame([], $requirements->computeMissingRequirements($user, null));

        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update([
            'nearby_match_estimate' => 500,
            'hardcoded_progress' => AiOnboardingTestSupport::answeredTagBlockProgress(),
        ]);

        $messageResponse = $this->postJson('/api/ai-onboarding/messages', ['message' => 'ادامه'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $response = $this->getJson('/api/ai-onboarding/status', ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertFalse($response['profile_text_synthesis_pending'] ?? true);

        $wrapUp = 'پروفایلت تقریباً آماده‌ست';
        $messages = $messageResponse['messages'] ?? [];
        $lastAssistant = collect($messages)->where('role', 'assistant')->last();
        $this->assertFalse(str_contains((string) ($lastAssistant['content'] ?? ''), $wrapUp));
    }

    public function test_onboarding_completes_after_end_drain(): void
    {
        $user = User::factory()->create(['display_name' => 'سارا']);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);

        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update([
            'nearby_match_estimate' => 500,
            'hardcoded_progress' => AiOnboardingTestSupport::answeredTagBlockProgress(),
            'match_feedback' => ['candidates' => [], 'entries' => [], 'current_index' => 0, 'completed' => true],
        ]);

        $this->postJson('/api/ai-onboarding/messages', ['message' => 'ادامه'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('onboarding_completed', true)
            ->assertJsonPath('completed', true);

        $user->refresh();
        $this->assertTrue($user->onboarding_completed);
        $this->assertSame(AiOnboardingSessionStatus::Completed, $session->fresh()->status);
    }

    public function test_nearby_estimate_not_set_mid_desired_flow_when_photo_disabled(): void
    {
        ['session' => $session] = $this->sessionAtLastDesiredBlock();

        $status = $this->getJson('/api/ai-onboarding/status', ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertSame('desired_tags_preferences', $status['conversation_phase'] ?? null);
        $this->assertNull($status['nearby_match_estimate'] ?? null);
        $this->assertFalse(
            ($session->hardcoded_progress['desired_tags_preferences']['answered'] ?? false) === true,
        );
    }

    public function test_last_desired_block_advances_to_match_preview_when_photo_disabled(): void
    {
        $this->sessionAtLastDesiredBlock();

        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'پاسخ بدون تگ'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertSame('match_preview', $response['conversation_phase'] ?? null);
        $estimate = $response['nearby_match_estimate'] ?? null;
        $this->assertNotNull($estimate);
        $this->assertGreaterThanOrEqual(100, $estimate);

        $session = AiOnboardingSession::query()->latest('id')->firstOrFail();
        $this->assertTrue(
            ($session->hardcoded_progress['desired_tags_preferences']['answered'] ?? false) === true,
        );
    }

    public function test_photo_disabled_advances_to_match_preview_after_valid_last_desired_answer(): void
    {
        $sharedTag = 'اهل سفر';
        $this->seedMatchPreviewCandidate('کاندید الف', TagType::Lifestyle, $sharedTag);
        $this->seedMatchPreviewCandidate('کاندید ب', TagType::Interests, 'اهل کتاب');

        ['user' => $user] = $this->sessionAtLastDesiredBlock();
        $desired = Tag::query()->firstOrCreate(
            ['name_normalized' => strtolower($sharedTag), 'type' => TagType::Lifestyle->value],
            ['name' => $sharedTag],
        );
        $user->tags()->syncWithoutDetaching([
            $desired->id => ['assignment_type' => TagAssignmentType::Desired->value, 'source' => TagSource::AiOnboarding->value],
        ]);

        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'پارتنر اسپرت و صادق'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertSame('match_preview', $response['conversation_phase'] ?? null);
        $estimate = $response['nearby_match_estimate'] ?? null;
        $this->assertNotNull($estimate);
        $this->assertGreaterThanOrEqual(100, $estimate);
        $this->assertLessThanOrEqual(2000, $estimate);

        $messages = collect($response['messages'] ?? [])->where('role', 'assistant')->pluck('content');
        $this->assertTrue(
            $messages->contains(fn (string $content): bool => str_contains($content, (string) $estimate)),
            'Expected nearby-match estimate message in transcript',
        );

        $pendingReplies = array_values(array_filter(
            $response['pending_replies'] ?? [],
            fn (mixed $reply) => is_string($reply) && trim($reply) !== '',
        ));
        $lastReply = trim((string) ($response['last_reply'] ?? ''));
        $this->assertTrue(
            $pendingReplies !== [] || $lastReply !== '',
            'Expected match-preview messages in last_reply or pending_replies',
        );
    }

    public function test_photo_disabled_empty_match_pool_advances_to_end_drain(): void
    {
        ['user' => $user] = $this->sessionAtLastDesiredBlock();

        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'پارتنر مهربون و صادق'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $pendingReplies = array_values(array_filter(
            $response['pending_replies'] ?? [],
            fn (mixed $reply) => is_string($reply) && trim($reply) !== '',
        ));
        $this->assertNotEmpty($pendingReplies, 'Expected match-preview estimate in pending_replies');
        $this->assertSame('match_preview', $response['conversation_phase'] ?? null);
        $this->assertNotNull($response['nearby_match_estimate'] ?? null);
        $this->assertFalse($response['match_preview']['feedback']['completed'] ?? true);
        $this->assertTrue($response['match_preview']['feedback']['no_candidates'] ?? false);

        $afterContinue = $this->postJson('/api/ai-onboarding/messages', ['message' => 'ادامه'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertTrue($afterContinue['onboarding_completed'] ?? false);
        $this->assertTrue($afterContinue['completed'] ?? false);
        $this->assertFalse($afterContinue['profile_text_synthesis_pending'] ?? true);
    }

    public function test_status_drains_stuck_end_step(): void
    {
        $user = User::factory()->create(['display_name' => 'سارا']);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);

        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update([
            'conversation_phase' => 'behavior_synthesis',
            'nearby_match_estimate' => 296,
            'hardcoded_progress' => AiOnboardingTestSupport::answeredTagBlockProgress(),
            'match_feedback' => ['candidates' => [], 'entries' => [], 'current_index' => 0, 'completed' => true, 'no_candidates' => true],
        ]);
        $session->update([
            'missing_requirements' => app(AiOnboardingRequirementsService::class)
                ->computeMissingRequirements($user, $session->fresh()),
        ]);

        $status = $this->getJson('/api/ai-onboarding/status', ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertTrue($status['onboarding_completed'] ?? false);
        $this->assertFalse($status['profile_text_synthesis_pending'] ?? true);
        $user->refresh();
        $this->assertTrue($user->onboarding_completed);
    }

    private function seedMatchPreviewCandidate(string $name, TagType $type, string $tagName): User
    {
        $candidate = User::factory()->create([
            'display_name' => $name,
            'onboarding_completed' => true,
            'gender' => Gender::Male,
            'has_face_in_profile' => true,
        ]);
        $candidate->profilePhotos()->create([
            'storage_path' => "p/{$name}.jpg",
            'is_primary' => true,
            'face_detected' => true,
        ]);

        $tag = Tag::query()->firstOrCreate(
            ['name_normalized' => strtolower($tagName), 'type' => $type->value],
            ['name' => $tagName],
        );
        $candidate->tags()->syncWithoutDetaching([
            $tag->id => ['assignment_type' => TagAssignmentType::Self->value, 'source' => TagSource::AiOnboarding->value],
        ]);

        return $candidate;
    }

    private function disablePhotoStep(): void
    {
        AiOnboardingStep::query()->where('key', 'photo')->update(['enabled' => false]);
        app(OnboardingStepRegistry::class)->flushCache();
    }

    /** @return array{user: User, session: AiOnboardingSession} */
    private function sessionAtLastDesiredBlock(): array
    {
        $user = User::factory()->create(['display_name' => 'سارا', 'gender' => Gender::Female]);
        $user = AiOnboardingTestSupport::seedLocation($user);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);

        $user->tags()
            ->wherePivot('assignment_type', TagAssignmentType::Desired->value)
            ->whereIn('tags.type', [TagType::Interests->value, TagType::Personality->value])
            ->detach();

        $user->tags()
            ->where('tags.type', TagType::Behavior->value)
            ->detach();

        $this->disablePhotoStep();
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);

        $session->update([
            'hardcoded_progress' => AiOnboardingTestSupport::progressBeforeLastDesiredBlock(),
        ]);

        $session->refresh();
        $requirements = app(AiOnboardingRequirementsService::class);
        $session->update([
            'missing_requirements' => $requirements->computeMissingRequirements($user, $session),
        ]);

        return ['user' => $user, 'session' => $session->fresh()];
    }
}
