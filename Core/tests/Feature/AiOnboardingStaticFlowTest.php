<?php

namespace Tests\Feature;

use App\Enums\AiOnboardingSessionKind;
use App\Enums\AiOnboardingSessionStatus;
use App\Models\AiOnboardingSession;
use App\Models\AiOnboardingStep;
use App\Models\User;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiOnboardingStaticFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class]);
    }

    public function test_default_steps_match_locked_keys_and_kinds(): void
    {
        $steps = OnboardingStepDefaults::defaultSteps();
        $keys = array_column($steps, 'key');
        $kinds = array_column($steps, 'kind');

        $this->assertSame([
            'base_data_display_name',
            'base_data_gender',
            'base_data_birth_date',
            'location',
            'startConversionAfterLocation',
            'looking_for',
            'self_appearance',
            'self_tags_life_values',
            'desired_tags_appearance',
            'desired_tags_preferences',
            'photo',
            'match_preview',
            'behavior_synthesis',
            'confirm',
        ], $keys);

        $this->assertSame('hardcoded_message', $kinds[4]);
        $this->assertSame('looking_for', $kinds[5]);
        $this->assertSame('own_tag_appearance', $kinds[6]);
        $this->assertSame(['Personality', 'Habits', 'Lifestyle', 'Interests', 'Values'], $steps[7]['tag_types']);
        $this->assertSame(['Appearance'], $steps[8]['tag_types']);
        $this->assertSame(['Personality', 'Habits', 'Lifestyle', 'Interests', 'Values'], $steps[9]['tag_types']);
    }

    public function test_new_session_has_null_steps_snapshot_and_uses_merged_flow(): void
    {
        $user = User::factory()->create(['display_name' => 'Sara']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertNull($session->steps_snapshot);

        $resolved = app(OnboardingStepRegistry::class)->resolveStepsFor($session);
        $this->assertSame(
            array_column(OnboardingStepDefaults::defaultSteps(), 'key'),
            array_column($resolved, 'key'),
        );
    }

    public function test_db_prompt_overlay_is_live_for_new_sessions(): void
    {
        AiOnboardingStep::query()->where('key', 'base_data_display_name')->update([
            'prompts' => [
                'ask' => [
                    'fa' => 'اسم سفارشی از دیتابیس؟',
                    'en' => 'Custom DB name?',
                ],
                'error' => [
                    'fa' => 'خطا',
                    'en' => 'Error',
                ],
            ],
        ]);
        app(OnboardingStepRegistry::class)->flushCache();

        $merged = app(OnboardingStepRegistry::class)->findByKey('base_data_display_name');
        $this->assertSame('اسم سفارشی از دیتابیس؟', $merged['prompts']['ask']['fa'] ?? null);

        $prompt = app(OnboardingStepRegistry::class)->prompt($merged, 'ask', 'fa');
        $this->assertSame('اسم سفارشی از دیتابیس؟', $prompt);
    }

    public function test_empty_db_prompt_falls_back_to_code_default(): void
    {
        AiOnboardingStep::query()->where('key', 'base_data_display_name')->update([
            'prompts' => [
                'ask' => ['fa' => '', 'en' => ''],
            ],
        ]);
        app(OnboardingStepRegistry::class)->flushCache();

        $defaults = OnboardingStepDefaults::defaultSteps()[0]['prompts']['ask']['fa'];
        $prompt = app(OnboardingStepRegistry::class)->prompt(
            app(OnboardingStepRegistry::class)->findByKey('base_data_display_name'),
            'ask',
            'fa',
        );
        $this->assertSame($defaults, $prompt);
    }

    public function test_legacy_snapshot_is_honored_until_session_completes(): void
    {
        $user = User::factory()->create(['display_name' => 'Legacy']);
        Sanctum::actingAs($user);

        $legacy = [
            [
                'key' => 'base_data_display_name',
                'kind' => 'base_data_display_name',
                'tag_types' => [],
                'assignment_type' => null,
                'single_question_only' => true,
                'sort_order' => 10,
                'prompts' => [
                    'ask' => ['fa' => 'اسم لگاسی؟', 'en' => 'Legacy name?'],
                    'error' => ['fa' => 'خطا', 'en' => 'err'],
                ],
                'extraction_config' => null,
            ],
            [
                'key' => 'confirm',
                'kind' => 'confirm',
                'tag_types' => [],
                'assignment_type' => null,
                'single_question_only' => true,
                'sort_order' => 20,
                'prompts' => [
                    'followup' => ['fa' => 'تموم', 'en' => 'done'],
                    'celebrate' => ['fa' => 'تبریک', 'en' => 'yay'],
                ],
                'extraction_config' => null,
            ],
        ];

        $session = AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'kind' => AiOnboardingSessionKind::Initial,
            'messages' => [['role' => 'assistant', 'content' => 'اسم لگاسی؟']],
            'missing_requirements' => ['display_name'],
            'steps_snapshot' => $legacy,
        ]);

        $resolved = app(OnboardingStepRegistry::class)->resolveStepsFor($session);
        $this->assertCount(2, $resolved);
        $this->assertSame(['base_data_display_name', 'confirm'], array_column($resolved, 'key'));

        $fresh = AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'kind' => AiOnboardingSessionKind::Initial,
            'messages' => [],
            'missing_requirements' => [],
            'steps_snapshot' => null,
        ]);
        $this->assertSame(
            array_column(OnboardingStepDefaults::defaultSteps(), 'key'),
            array_column(app(OnboardingStepRegistry::class)->resolveStepsFor($fresh), 'key'),
        );
    }

    public function test_status_contract_smoke_after_start(): void
    {
        $user = User::factory()->create(['display_name' => 'Smoke']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')
            ->assertOk()
            ->assertJsonStructure([
                'session_id',
                'status',
                'onboarding_completed',
                'session_kind',
                'messages',
                'missing_requirements',
                'conversation_phase',
                'last_reply',
                'pending_replies',
                'tags',
                'match_preview',
            ]);
    }
}
