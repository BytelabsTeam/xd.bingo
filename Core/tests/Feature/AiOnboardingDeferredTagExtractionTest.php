<?php

namespace Tests\Feature;

use App\Contracts\Ai\AiRegistrationProviderInterface;
use App\DTO\Ai\SoftTagsExtractionResult;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Jobs\ExtractOnboardingCollectableTagsJob;
use App\Models\AiOnboardingSession;
use App\Models\Tag;
use App\Models\User;
use App\Services\Ai\Onboarding\OnboardingCollectableTagExtractionCoordinator;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class AiOnboardingDeferredTagExtractionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        $this->seed(AiOnboardingStepsSeeder::class);
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();
    }

    public function test_tag_message_does_not_call_extract_during_chat(): void
    {
        $this->seedLocationCatalog();

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $provider = app(AiRegistrationProviderInterface::class);
        $mock = \Mockery::mock($provider)->makePartial();
        $mock->shouldNotReceive('extractSelfSoftTags');
        $mock->shouldNotReceive('extractDesiredAppearanceTags');
        $mock->shouldNotReceive('extractDesiredSoftTags');
        $this->instance(AiRegistrationProviderInterface::class, $mock);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'])->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'اجتماعی و ورزشی'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('conversation_phase', 'desired_tags_appearance');
    }

    public function test_batch_extract_queues_once_and_run_assigns_catalog_ids(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        AiOnboardingTestSupport::fulfillRequirements($user);
        $tag = Tag::query()->create([
            'name' => 'برون‌گرا',
            'name_normalized' => mb_strtolower('برون‌گرا'),
            'type' => TagType::Personality,
            'is_active' => true,
        ]);
        $user->tags()->detach();

        $extractCalls = 0;
        $provider = app(AiRegistrationProviderInterface::class);
        $mock = \Mockery::mock($provider)->makePartial();
        $mock->shouldReceive('extractSelfSoftTags')
            ->once()
            ->andReturnUsing(function () use (&$extractCalls, $tag): SoftTagsExtractionResult {
                $extractCalls++;

                return new SoftTagsExtractionResult(tagIds: [$tag->id]);
            });
        $mock->shouldReceive('extractDesiredAppearanceTags')
            ->andReturn(new \App\DTO\Ai\DesiredAppearanceExtractionResult);
        $mock->shouldReceive('extractDesiredSoftTags')
            ->andReturn(new SoftTagsExtractionResult);
        $this->instance(AiRegistrationProviderInterface::class, $mock);

        $session = AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => \App\Enums\AiOnboardingSessionStatus::InProgress,
            'messages' => [
                ['role' => 'assistant', 'content' => 'سوال تست'],
                ['role' => 'user', 'content' => 'پاسخ تست'],
            ],
            'steps_snapshot' => null,
            'hardcoded_progress' => [
                'self_tags_life_values' => ['answered' => true, 'answer' => 'پاسخ تست'],
                'desired_tags_appearance' => ['answered' => true],
                'desired_tags_preferences' => ['answered' => true],
            ],
            'photo_skipped_at' => now(),
            'match_feedback' => ['completed' => true, 'candidates' => [], 'entries' => []],
        ]);

        app(OnboardingCollectableTagExtractionCoordinator::class)
            ->extractBatchIfNeeded($user->fresh(), $session->fresh(), 'fa');

        Queue::assertPushed(ExtractOnboardingCollectableTagsJob::class);
        $this->assertSame(0, $extractCalls);
        $this->assertNull($session->fresh()->collectable_tag_extraction['extracted_at'] ?? null);

        app(OnboardingCollectableTagExtractionCoordinator::class)
            ->extractBatchIfNeeded($user->fresh(), $session->fresh(), 'fa');
        Queue::assertPushed(ExtractOnboardingCollectableTagsJob::class, 1);

        app(OnboardingCollectableTagExtractionCoordinator::class)
            ->runExtraction($user->fresh(), $session->fresh(), 'fa');

        $this->assertSame(1, $extractCalls);
        $this->assertGreaterThanOrEqual(
            1,
            $user->fresh()->tags()->wherePivot('assignment_type', TagAssignmentType::Self->value)->count(),
        );
        $this->assertNotNull($session->fresh()->collectable_tag_extraction['extracted_at'] ?? null);
    }

    private function seedLocationCatalog(): void
    {
        $country = \App\Models\Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = \App\Models\Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-deferred-'.uniqid(),
            'sort_order' => 1,
        ]);
        \App\Models\City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-deferred-'.uniqid(),
            'sort_order' => 1,
        ]);
    }
}
