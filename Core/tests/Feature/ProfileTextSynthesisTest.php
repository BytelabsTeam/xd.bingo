<?php

namespace Tests\Feature;

use App\Contracts\Ai\AiRegistrationProviderInterface;
use App\DTO\Ai\ProfileTextSynthesisResult;
use App\Enums\AiOnboardingSessionStatus;
use App\Enums\PublicProfileContext;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Http\Resources\PublicProfileResource;
use App\Jobs\SynthesizeOnboardingProfileTextJob;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\Onboarding\OnboardingBehaviorSynthesisCoordinator;
use App\Services\Ai\Onboarding\OnboardingProfileTextSynthesisCoordinator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;

class ProfileTextSynthesisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class]);
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();
    }

    public function test_profile_and_public_profile_expose_self_and_desired_text(): void
    {
        $user = User::factory()->create([
            'self_text' => 'آدم اجتماعی و خونگرمه.',
            'desired_text' => 'دنبال کسی اهل گفتگو است.',
            'bio' => 'bio',
        ]);

        $public = (new PublicProfileResource($user, PublicProfileContext::Discovery))
            ->toArray(Request::create('/'));
        $this->assertSame('آدم اجتماعی و خونگرمه.', $public['self_text']);
        $this->assertSame('دنبال کسی اهل گفتگو است.', $public['desired_text']);
    }

    public function test_public_profile_hides_texts_when_bio_is_hidden(): void
    {
        $user = User::factory()->create([
            'self_text' => 'hidden self',
            'desired_text' => 'hidden desired',
            'bio' => 'hidden bio',
        ]);

        $public = (new PublicProfileResource($user, PublicProfileContext::DirectChat))
            ->toArray(Request::create('/'));

        $this->assertNull($public['bio']);
        $this->assertNull($public['self_text']);
        $this->assertNull($public['desired_text']);
    }

    public function test_profile_text_synthesis_writes_fields_and_clears_pending(): void
    {
        Queue::fake();

        $user = User::factory()->create([
            'display_name' => 'سارا',
            'self_text' => null,
            'desired_text' => null,
        ]);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $session = $this->lastStageSession($user);

        $coordinator = app(OnboardingProfileTextSynthesisCoordinator::class);
        $this->assertTrue($coordinator->queueIfNeeded($user, $session->fresh(), 'fa'));
        Queue::assertPushed(SynthesizeOnboardingProfileTextJob::class);

        $coordinator->run($session->fresh(), 'fa');

        $user = $user->fresh();
        $this->assertNotNull($user->self_text);
        $this->assertNotNull($user->desired_text);

        $session = $session->fresh();
        $this->assertNotNull($session->profile_text_synthesis['synthesized_at'] ?? null);
        $this->assertFalse($coordinator->isPending($session));
    }

    public function test_queue_is_idempotent_when_already_queued_or_synthesized(): void
    {
        Queue::fake();

        $user = User::factory()->create(['display_name' => 'سارا']);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $session = $this->lastStageSession($user, [
            'profile_text_synthesis' => ['queued_at' => now()->toIso8601String()],
        ]);

        $coordinator = app(OnboardingProfileTextSynthesisCoordinator::class);
        $this->assertTrue($coordinator->queueIfNeeded($user, $session->fresh(), 'fa'));
        Queue::assertNothingPushed();

        $session->update([
            'profile_text_synthesis' => [
                'queued_at' => now()->toIso8601String(),
                'synthesized_at' => now()->toIso8601String(),
            ],
        ]);
        $this->assertFalse($coordinator->queueIfNeeded($user, $session->fresh(), 'fa'));
    }

    public function test_queues_after_onboarding_completed_when_extracted(): void
    {
        Queue::fake();

        $user = User::factory()->create([
            'display_name' => 'سارا',
            'onboarding_completed' => true,
        ]);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $session = AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::Completed,
            'messages' => [['role' => 'user', 'content' => 'hi']],
            'collectable_tag_extraction' => ['extracted_at' => now()->toIso8601String()],
            'missing_requirements' => [],
            'match_feedback' => [
                'candidates' => [],
                'entries' => [],
                'current_index' => 0,
                'completed' => true,
            ],
        ]);

        $this->assertTrue(
            app(OnboardingProfileTextSynthesisCoordinator::class)
                ->queueIfNeeded($user, $session, 'fa'),
        );
        Queue::assertPushed(SynthesizeOnboardingProfileTextJob::class);
    }

    public function test_does_not_queue_until_tags_extracted(): void
    {
        Queue::fake();

        $user = User::factory()->create(['display_name' => 'سارا']);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $session = $this->lastStageSession($user, [
            'collectable_tag_extraction' => null,
        ]);

        $this->assertFalse(
            app(OnboardingProfileTextSynthesisCoordinator::class)
                ->queueIfNeeded($user, $session->fresh(), 'fa'),
        );
        Queue::assertNothingPushed();
    }

    public function test_does_not_queue_while_match_preview_feedback_incomplete(): void
    {
        Queue::fake();

        $user = User::factory()->create(['display_name' => 'سارا']);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $session = $this->lastStageSession($user, [
            'steps_snapshot' => [
                ['kind' => 'match_preview', 'extraction_config' => ['candidate_count' => 3]],
            ],
            'match_feedback' => [
                'candidates' => [['user_id' => 1]],
                'entries' => [],
                'current_index' => 0,
                'completed' => false,
            ],
        ]);

        $coordinator = app(OnboardingProfileTextSynthesisCoordinator::class);
        $this->assertFalse($coordinator->queueIfNeeded($user, $session->fresh(), 'fa'));
        Queue::assertNothingPushed();

        $session->update([
            'profile_text_synthesis' => ['queued_at' => now()->toIso8601String()],
        ]);
        $this->assertFalse($coordinator->isPending($session->fresh()));
    }

    public function test_desired_provider_failure_still_writes_self_text_fail_soft(): void
    {
        $user = User::factory()->create([
            'display_name' => 'سارا',
            'self_text' => null,
            'desired_text' => null,
        ]);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $session = $this->lastStageSession($user, [
            'profile_text_synthesis' => ['queued_at' => now()->toIso8601String()],
        ]);

        $provider = app(AiRegistrationProviderInterface::class);
        $mock = \Mockery::mock($provider)->makePartial();
        $mock->shouldReceive('synthesizeProfileSelfText')
            ->once()
            ->andReturn(new ProfileTextSynthesisResult(text: 'self ok'));
        $mock->shouldReceive('synthesizeProfileDesiredText')
            ->once()
            ->andThrow(new \RuntimeException('desired provider down'));
        $this->instance(AiRegistrationProviderInterface::class, $mock);

        app(OnboardingProfileTextSynthesisCoordinator::class)->run($session->fresh(), 'fa');

        $user = $user->fresh();
        $this->assertSame('self ok', $user->self_text);
        $this->assertNull($user->desired_text);

        $meta = $session->fresh()->profile_text_synthesis;
        $this->assertNotNull($meta['synthesized_at'] ?? null);
        $this->assertFalse((bool) ($meta['self_failed'] ?? false));
        $this->assertTrue((bool) ($meta['desired_failed'] ?? false));
        $this->assertFalse((bool) ($meta['failed'] ?? false));
    }

    public function test_self_provider_failure_still_writes_desired_text_fail_soft(): void
    {
        $user = User::factory()->create([
            'display_name' => 'سارا',
            'self_text' => null,
            'desired_text' => null,
        ]);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $session = $this->lastStageSession($user, [
            'profile_text_synthesis' => ['queued_at' => now()->toIso8601String()],
        ]);

        $provider = app(AiRegistrationProviderInterface::class);
        $mock = \Mockery::mock($provider)->makePartial();
        $mock->shouldReceive('synthesizeProfileSelfText')
            ->once()
            ->andThrow(new \RuntimeException('self provider down'));
        $mock->shouldReceive('synthesizeProfileDesiredText')
            ->once()
            ->andReturn(new ProfileTextSynthesisResult(text: 'desired ok'));
        $this->instance(AiRegistrationProviderInterface::class, $mock);

        app(OnboardingProfileTextSynthesisCoordinator::class)->run($session->fresh(), 'fa');

        $user = $user->fresh();
        $this->assertNull($user->self_text);
        $this->assertSame('desired ok', $user->desired_text);

        $meta = $session->fresh()->profile_text_synthesis;
        $this->assertNotNull($meta['synthesized_at'] ?? null);
        $this->assertTrue((bool) ($meta['self_failed'] ?? false));
        $this->assertFalse((bool) ($meta['desired_failed'] ?? false));
        $this->assertFalse((bool) ($meta['failed'] ?? false));
    }

    public function test_both_provider_failures_mark_failed_without_throwing(): void
    {
        $user = User::factory()->create([
            'display_name' => 'سارا',
            'self_text' => null,
            'desired_text' => null,
        ]);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $session = $this->lastStageSession($user, [
            'profile_text_synthesis' => ['queued_at' => now()->toIso8601String()],
        ]);

        $provider = app(AiRegistrationProviderInterface::class);
        $mock = \Mockery::mock($provider)->makePartial();
        $mock->shouldReceive('synthesizeProfileSelfText')->once()->andThrow(new \RuntimeException('self down'));
        $mock->shouldReceive('synthesizeProfileDesiredText')->once()->andThrow(new \RuntimeException('desired down'));
        $this->instance(AiRegistrationProviderInterface::class, $mock);

        app(OnboardingProfileTextSynthesisCoordinator::class)->run($session->fresh(), 'fa');

        $user = $user->fresh();
        $this->assertNull($user->self_text);
        $this->assertNull($user->desired_text);

        $meta = $session->fresh()->profile_text_synthesis;
        $this->assertNotNull($meta['synthesized_at'] ?? null);
        $this->assertTrue($meta['failed'] ?? false);
    }

    public function test_run_does_not_overwrite_existing_texts_when_already_synthesized(): void
    {
        $user = User::factory()->create([
            'display_name' => 'سارا',
            'self_text' => 'keep-self',
            'desired_text' => 'keep-desired',
        ]);
        $session = $this->lastStageSession($user, [
            'profile_text_synthesis' => [
                'queued_at' => now()->toIso8601String(),
                'synthesized_at' => now()->toIso8601String(),
            ],
        ]);

        $provider = app(AiRegistrationProviderInterface::class);
        $mock = \Mockery::mock($provider)->makePartial();
        $mock->shouldReceive('synthesizeProfileSelfText')->never();
        $mock->shouldReceive('synthesizeProfileDesiredText')->never();
        $this->instance(AiRegistrationProviderInterface::class, $mock);

        app(OnboardingProfileTextSynthesisCoordinator::class)->run($session->fresh(), 'fa');

        $user = $user->fresh();
        $this->assertSame('keep-self', $user->self_text);
        $this->assertSame('keep-desired', $user->desired_text);
    }

    public function test_admin_force_run_only_fills_empty_fields(): void
    {
        $user = User::factory()->create([
            'display_name' => 'سارا',
            'self_text' => 'موجود',
            'desired_text' => null,
        ]);

        AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::Completed,
            'messages' => [
                ['role' => 'user', 'content' => 'دنبال آدم آروم می‌گردم'],
            ],
        ]);

        app(OnboardingProfileTextSynthesisCoordinator::class)
            ->forceRunForUser($user, 'fa', onlyFillEmpty: true);

        $user = $user->fresh();
        $this->assertSame('موجود', $user->self_text);
        $this->assertNotNull($user->desired_text);
    }

    public function test_force_run_without_session_throws(): void
    {
        $user = User::factory()->create();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No AI onboarding session for user.');

        app(OnboardingProfileTextSynthesisCoordinator::class)
            ->forceRunForUser($user, 'fa', onlyFillEmpty: true);
    }

    public function test_job_failed_handler_marks_synthesis_complete(): void
    {
        $user = User::factory()->create(['display_name' => 'سارا']);
        $session = $this->lastStageSession($user, [
            'profile_text_synthesis' => ['queued_at' => now()->toIso8601String()],
        ]);

        $job = new SynthesizeOnboardingProfileTextJob($session->id, 'fa');
        $job->failed(new \RuntimeException('worker boom'));

        $meta = $session->fresh()->profile_text_synthesis;
        $this->assertNotNull($meta['synthesized_at'] ?? null);
        $this->assertTrue($meta['failed'] ?? false);
        $this->assertFalse(
            app(OnboardingProfileTextSynthesisCoordinator::class)->isPending($session->fresh()),
        );
    }

    public function test_status_resource_exposes_profile_text_synthesis_pending(): void
    {
        $user = User::factory()->create(['display_name' => 'سارا']);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $session = $this->lastStageSession($user, [
            'profile_text_synthesis' => ['queued_at' => now()->toIso8601String()],
            'match_feedback' => [
                'candidates' => [],
                'entries' => [],
                'current_index' => 0,
                'completed' => true,
            ],
        ]);

        $payload = (new AiOnboardingStatusResource([
            'session' => $session->fresh(),
            'user' => $user->fresh(['profilePhotos', 'tags', 'ownTags', 'province.country']),
            'messages' => $session->messages ?? [],
            'pending_replies' => [],
            'last_reply' => null,
            'completed' => false,
            'onboarding_completed' => false,
        ]))->toArray(Request::create('/'));

        $this->assertTrue($payload['profile_text_synthesis_pending'] ?? false);
        $this->assertArrayHasKey('self_text', $payload);
        $this->assertArrayHasKey('desired_text', $payload);
        $this->assertArrayHasKey('own_tags', $payload);
        $this->assertArrayHasKey('tags', $payload);
        $this->assertTrue(
            app(OnboardingProfileTextSynthesisCoordinator::class)->isPending($session->fresh()),
        );
    }

    public function test_behavior_drain_completes_without_waiting_for_extract(): void
    {
        Queue::fake();

        $user = User::factory()->create([
            'display_name' => 'سارا',
            'self_text' => null,
            'desired_text' => null,
        ]);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $user->tags()->where('tags.type', 'Behavior')->detach();
        $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);

        $session = $this->lastStageSession($user, [
            'collectable_tag_extraction' => null,
            'match_feedback' => [
                'candidates' => [],
                'entries' => [],
                'current_index' => 0,
                'completed' => true,
            ],
            'hardcoded_progress' => AiOnboardingTestSupport::answeredTagBlockProgress(),
            'photo_skipped_at' => now(),
        ]);

        $result = app(OnboardingBehaviorSynthesisCoordinator::class)
            ->drainIfNeeded($user, $session->fresh(), 'fa');

        $this->assertNotNull($result);
        $this->assertTrue((bool) $user->fresh()->onboarding_completed);
        $this->assertNull($user->fresh()->self_text);
        Queue::assertPushed(\App\Jobs\ExtractOnboardingCollectableTagsJob::class);
        Queue::assertNotPushed(SynthesizeOnboardingProfileTextJob::class);
    }

    public function test_own_profile_api_includes_profile_texts(): void
    {
        $user = User::factory()->create([
            'self_text' => 'self blurb',
            'desired_text' => 'desired blurb',
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('self_text', 'self blurb')
            ->assertJsonPath('desired_text', 'desired blurb')
            ->assertJsonMissingPath('tags');
    }

    public function test_ai_onboarding_status_includes_profile_texts_and_own_tags(): void
    {
        $user = User::factory()->create([
            'self_text' => 'status self',
            'desired_text' => 'status desired',
            'onboarding_completed' => false,
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $this->getJson('/api/ai-onboarding/status')
            ->assertOk()
            ->assertJsonPath('self_text', 'status self')
            ->assertJsonPath('desired_text', 'status desired')
            ->assertJsonStructure(['own_tags', 'tags' => ['self', 'desired']]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function lastStageSession(User $user, array $extra = []): AiOnboardingSession
    {
        return AiOnboardingSession::query()->create(array_merge([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'messages' => [
                ['role' => 'assistant', 'content' => 'درباره خودت بگو'],
                ['role' => 'user', 'content' => 'دوست دارم با آدما باشم'],
            ],
            'collectable_tag_extraction' => [
                'extracted_at' => now()->toIso8601String(),
            ],
            'missing_requirements' => [],
            'match_feedback' => [
                'candidates' => [],
                'entries' => [],
                'current_index' => 0,
                'completed' => true,
            ],
        ], $extra));
    }
}
