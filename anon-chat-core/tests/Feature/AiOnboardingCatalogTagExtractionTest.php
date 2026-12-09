<?php

namespace Tests\Feature;

use App\Enums\AiOnboardingSessionStatus;
use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Jobs\ExtractOnboardingCollectableTagsJob;
use App\Jobs\SynthesizeOnboardingProfileTextJob;
use App\Models\AiOnboardingSession;
use App\Models\Tag;
use App\Models\User;
use App\Services\Ai\Onboarding\OnboardingCollectableTagExtractionCoordinator;
use App\Services\Ai\Onboarding\OnboardingTagAssignmentService;
use App\Services\Ai\Onboarding\OnboardingTagExtractEvidenceBuilder;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class AiOnboardingCatalogTagExtractionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class]);
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();
    }

    public function test_apply_catalog_ids_caps_five_per_type_and_drops_unknown(): void
    {
        $user = User::factory()->create();
        $ids = [];
        for ($i = 0; $i < 7; $i++) {
            $ids[] = Tag::query()->create([
                'name' => "Personality {$i}",
                'name_normalized' => "personality {$i}",
                'type' => TagType::Personality,
                'is_active' => true,
            ])->id;
        }
        $ids[] = 999999;

        $assigned = app(OnboardingTagAssignmentService::class)->applyCatalogTagIds(
            $user,
            $ids,
            TagAssignmentType::Self,
            [TagType::Personality],
        );

        $this->assertSame(5, $assigned);
        $this->assertSame(
            5,
            $user->fresh()->tags()->where('tags.type', TagType::Personality)->count(),
        );
    }

    public function test_desired_appearance_omits_null_and_unmentioned_groups(): void
    {
        $user = User::factory()->create();
        $height = Tag::query()->firstOrCreate(
            [
                'name_normalized' => mb_strtolower('قد بلند'),
                'type' => TagType::Appearance,
            ],
            [
                'name' => 'قد بلند',
                'is_active' => true,
            ],
        );
        $style = Tag::query()->firstOrCreate(
            [
                'name_normalized' => mb_strtolower('تیپ اسپرت'),
                'type' => TagType::Appearance,
            ],
            [
                'name' => 'تیپ اسپرت',
                'is_active' => true,
            ],
        );

        $groups = [
            [
                'slug' => 'height',
                'selection_mode' => 'single',
                'max' => 1,
                'options' => [['id' => $height->id, 'name' => $height->name]],
            ],
            [
                'slug' => 'style',
                'selection_mode' => 'multi',
                'max' => 3,
                'options' => [['id' => $style->id, 'name' => $style->name]],
            ],
        ];

        $assigned = app(OnboardingTagAssignmentService::class)->applyDesiredAppearanceByGroup(
            $user,
            ['height' => $height->id, 'style' => null],
            $groups,
        );

        $this->assertSame(1, $assigned);
        $this->assertTrue($user->fresh()->tags->contains('id', $height->id));
        $this->assertFalse($user->fresh()->tags->contains('id', $style->id));
    }

    public function test_appearance_groups_filter_to_opposite_partner_gender(): void
    {
        Tag::query()->firstOrCreate(
            [
                'name_normalized' => mb_strtolower('صورت بدون ریش'),
                'type' => TagType::Appearance,
            ],
            [
                'name' => 'صورت بدون ریش',
                'is_active' => true,
            ],
        );
        Tag::query()->firstOrCreate(
            [
                'name_normalized' => mb_strtolower('بدون آرایش'),
                'type' => TagType::Appearance,
            ],
            [
                'name' => 'بدون آرایش',
                'is_active' => true,
            ],
        );
        Tag::query()->firstOrCreate(
            [
                'name_normalized' => mb_strtolower('قد بلند'),
                'type' => TagType::Appearance,
            ],
            [
                'name' => 'قد بلند',
                'is_active' => true,
            ],
        );

        $builder = app(OnboardingTagExtractEvidenceBuilder::class);

        $forMalePartner = collect($builder->appearanceGroupsForPartner(Gender::Male))->pluck('slug');
        $this->assertContains('beard', $forMalePartner->all());
        $this->assertNotContains('makeup', $forMalePartner->all());
        $this->assertContains('height', $forMalePartner->all());

        $forFemalePartner = collect($builder->appearanceGroupsForPartner(Gender::Female))->pluck('slug');
        $this->assertContains('makeup', $forFemalePartner->all());
        $this->assertNotContains('beard', $forFemalePartner->all());

        $forUnknown = collect($builder->appearanceGroupsForPartner(null))->pluck('slug');
        $this->assertContains('beard', $forUnknown->all());
        $this->assertContains('makeup', $forUnknown->all());
    }

    public function test_appearance_step_qa_uses_that_step_answer_not_later_preferences(): void
    {
        $user = User::factory()->create();
        $appearanceAsk = 'ظاهر کسی که برات جذابه بیشتر چه جوریه؟ قد و هیکلش، موهاش، و استایلش رو یه کم توصیف کن — مثلاً اسپرت، مینیمال، کژوال، رسمی…';
        $preferencesAsk = 'تو پارتنر دنبال چی می‌گردی؟';

        $session = AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'messages' => [
                [
                    'role' => 'assistant',
                    'content' => 'خوب! حالا می‌خوام بدونم توی یه پارتنر دنبال چی می‌گردی 🌟 '.$appearanceAsk,
                ],
                [
                    'role' => 'user',
                    'content' => 'دوست دارم قد کوتاه باشه و باسن بزرگی داشته باشه خوش فرم و شکم لاغری داشته باشه موهای بلند صافی داشته باشه و چشمشم مشکلی باشه',
                ],
                ['role' => 'assistant', 'content' => $preferencesAsk],
                ['role' => 'user', 'content' => 'آدم آروم و اهل گفتگو'],
            ],
            'hardcoded_progress' => AiOnboardingTestSupport::answeredTagBlockProgress(),
        ]);

        $qa = app(OnboardingTagExtractEvidenceBuilder::class)
            ->stepQa($session, OnboardingTagExtractEvidenceBuilder::STEP_DESIRED_APPEARANCE, 'fa');

        $this->assertStringContainsString('قد کوتاه', $qa['answer']);
        $this->assertStringNotContainsString('اهل گفتگو', $qa['answer']);
    }

    public function test_step_qa_prefers_stored_progress_answer(): void
    {
        $user = User::factory()->create();
        $session = AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'messages' => [
                ['role' => 'user', 'content' => 'later unrelated'],
            ],
            'hardcoded_progress' => [
                'desired_tags_appearance' => [
                    'answered' => true,
                    'answer' => 'قد کوتاه و موی بلند',
                ],
            ],
        ]);

        $qa = app(OnboardingTagExtractEvidenceBuilder::class)
            ->stepQa($session, OnboardingTagExtractEvidenceBuilder::STEP_DESIRED_APPEARANCE, 'fa');

        $this->assertSame('قد کوتاه و موی بلند', $qa['answer']);
    }

    public function test_match_preview_block_includes_verdict_reason_and_candidate_self_tags(): void
    {
        $appearance = Tag::query()->firstOrCreate(
            [
                'name_normalized' => mb_strtolower('قد بلند'),
                'type' => TagType::Appearance,
            ],
            [
                'name' => 'قد بلند',
                'is_active' => true,
            ],
        );
        $soft = Tag::query()->firstOrCreate(
            [
                'name_normalized' => mb_strtolower('خونگرم'),
                'type' => TagType::Personality,
            ],
            [
                'name' => 'خونگرم',
                'is_active' => true,
            ],
        );
        $candidate = User::factory()->create();
        $candidate->tags()->attach([
            $appearance->id => ['assignment_type' => TagAssignmentType::Self->value],
            $soft->id => ['assignment_type' => TagAssignmentType::Self->value],
        ]);

        $user = User::factory()->create();
        $session = AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'match_feedback' => [
                'completed' => true,
                'candidates' => [['user_id' => $candidate->id, 'score' => 80]],
                'entries' => [[
                    'candidate_id' => $candidate->id,
                    'liked' => true,
                    'reason' => 'قیافه‌ش قشنگ بود',
                ]],
            ],
        ]);

        $block = app(OnboardingTagExtractEvidenceBuilder::class)->matchPreviewBlock($session);

        $this->assertStringContainsString('[liked]', $block);
        $this->assertStringContainsString('قیافه‌ش قشنگ بود', $block);
        $this->assertStringContainsString("قد بلند (id={$appearance->id})", $block);
        $this->assertStringContainsString("خونگرم (id={$soft->id}, Personality)", $block);
        $this->assertStringContainsString('Do NOT copy every tag', $block);
    }

    public function test_desired_extracts_receive_match_preview_evidence(): void
    {
        $user = User::factory()->create(['gender' => Gender::Male]);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        AiOnboardingTestSupport::seedMockCatalogTags();
        $user->tags()->detach();

        $soft = Tag::query()->create([
            'name' => 'اهل سفر',
            'name_normalized' => mb_strtolower('اهل سفر'),
            'type' => TagType::Lifestyle,
            'is_active' => true,
        ]);
        $candidate = User::factory()->create();
        $candidate->tags()->attach([
            $soft->id => ['assignment_type' => TagAssignmentType::Self->value],
        ]);

        $appearanceContexts = [];
        $softContexts = [];
        $provider = app(\App\Contracts\Ai\AiRegistrationProviderInterface::class);
        $mock = \Mockery::mock($provider)->makePartial();
        $mock->shouldReceive('extractSelfSoftTags')
            ->andReturn(new \App\DTO\Ai\SoftTagsExtractionResult);
        $mock->shouldReceive('extractDesiredAppearanceTags')
            ->once()
            ->andReturnUsing(function (array $messages, array $context) use (&$appearanceContexts): \App\DTO\Ai\DesiredAppearanceExtractionResult {
                $appearanceContexts[] = $context;

                return new \App\DTO\Ai\DesiredAppearanceExtractionResult;
            });
        $mock->shouldReceive('extractDesiredSoftTags')
            ->once()
            ->andReturnUsing(function (array $messages, array $context) use (&$softContexts): \App\DTO\Ai\SoftTagsExtractionResult {
                $softContexts[] = $context;

                return new \App\DTO\Ai\SoftTagsExtractionResult;
            });
        $this->instance(\App\Contracts\Ai\AiRegistrationProviderInterface::class, $mock);

        $session = AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'hardcoded_progress' => [
                'self_tags_life_values' => ['answered' => true, 'answer' => 'اجتماعی'],
                'desired_tags_appearance' => ['answered' => true, 'answer' => ''],
                'desired_tags_preferences' => ['answered' => true, 'answer' => ''],
            ],
            'photo_skipped_at' => now(),
            'match_feedback' => [
                'completed' => true,
                'candidates' => [['user_id' => $candidate->id, 'score' => 70]],
                'entries' => [[
                    'candidate_id' => $candidate->id,
                    'liked' => true,
                    'reason' => 'اهل سفر بود',
                ]],
            ],
        ]);

        app(OnboardingCollectableTagExtractionCoordinator::class)
            ->runExtraction($user->fresh(), $session->fresh(), 'fa');

        $this->assertNotEmpty($appearanceContexts);
        $this->assertNotEmpty($softContexts);
        $this->assertStringContainsString('اهل سفر', (string) ($appearanceContexts[0]['match_preview'] ?? ''));
        $this->assertStringContainsString('[liked]', (string) ($appearanceContexts[0]['match_preview'] ?? ''));
        $this->assertStringContainsString('اهل سفر', (string) ($softContexts[0]['match_preview'] ?? ''));
        $this->assertStringContainsString('اهل سفر بود', (string) ($softContexts[0]['match_preview'] ?? ''));
    }

    public function test_apply_desired_appearance_accepts_persian_group_keys(): void
    {
        $user = User::factory()->create();
        $height = Tag::query()->firstOrCreate(
            [
                'name_normalized' => mb_strtolower('قد کوتاه'),
                'type' => TagType::Appearance,
            ],
            [
                'name' => 'قد کوتاه',
                'is_active' => true,
            ],
        );

        $groups = [[
            'slug' => 'height',
            'name' => 'قد',
            'selection_mode' => 'single',
            'max' => 1,
            'options' => [['id' => $height->id, 'name' => $height->name]],
        ]];

        $assigned = app(OnboardingTagAssignmentService::class)->applyDesiredAppearanceByGroup(
            $user,
            ['قد' => 'قد کوتاه'],
            $groups,
        );

        $this->assertSame(1, $assigned);
        $this->assertTrue($user->fresh()->tags->contains('id', $height->id));
    }

    public function test_job_assigns_catalog_ids_then_queues_profile_text(): void
    {
        Queue::fake();

        $user = User::factory()->create(['gender' => Gender::Female]);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        AiOnboardingTestSupport::seedMockCatalogTags();
        $user->tags()->detach();

        $session = AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'messages' => [
                ['role' => 'assistant', 'content' => 'خودت چه جور آدمی هستی؟'],
                ['role' => 'user', 'content' => 'اجتماعی و اهل ورزش'],
            ],
            'hardcoded_progress' => [
                'self_tags_life_values' => ['answered' => true, 'answer' => 'اجتماعی و اهل ورزش'],
                'desired_tags_appearance' => ['answered' => true],
                'desired_tags_preferences' => ['answered' => true],
            ],
            'photo_skipped_at' => now(),
            'match_feedback' => [
                'completed' => true,
                'candidates' => [],
                'entries' => [['liked' => true, 'reason' => 'خونگرم']],
            ],
        ]);

        (new ExtractOnboardingCollectableTagsJob($session->id, 'fa'))->handle();

        $this->assertNotNull($session->fresh()->collectable_tag_extraction['extracted_at'] ?? null);
        $this->assertGreaterThanOrEqual(
            1,
            $user->fresh()->tags()->wherePivot('assignment_type', TagAssignmentType::Self->value)->count(),
        );
        Queue::assertPushed(SynthesizeOnboardingProfileTextJob::class);
    }

    public function test_force_backfill_reruns_extract_sync(): void
    {
        $user = User::factory()->create(['gender' => Gender::Male]);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        AiOnboardingTestSupport::seedMockCatalogTags();

        AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::Completed,
            'messages' => [
                ['role' => 'user', 'content' => 'آدم آروم و کتاب‌خوان'],
            ],
            'hardcoded_progress' => AiOnboardingTestSupport::answeredTagBlockProgress(),
            'collectable_tag_extraction' => ['extracted_at' => now()->toIso8601String()],
        ]);

        app(OnboardingCollectableTagExtractionCoordinator::class)
            ->forceBackfillForUser($user, 'fa');

        $this->assertNotNull(
            AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->first()
                ?->collectable_tag_extraction['extracted_at'] ?? null,
        );
    }
}
