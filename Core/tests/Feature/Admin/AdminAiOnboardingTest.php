<?php

namespace Tests\Feature\Admin;

use App\Enums\AiOnboardingStepKind;
use App\Enums\ProductSettingKey;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;

class AdminAiOnboardingTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        $this->seed(AiOnboardingStepsSeeder::class);
    }

    public function test_index_lists_canonical_steps_in_code_order(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/ai-onboarding/steps')->assertOk();
        $keys = collect($response->json('data'))->pluck('key')->all();
        $expected = array_column(OnboardingStepDefaults::defaultSteps(), 'key');

        $this->assertSame($expected, $keys);
        $this->assertSame('startConversionAfterLocation', $keys[4]);
        $this->assertSame('looking_for', $keys[5]);
        $this->assertSame('self_appearance', $keys[6]);
    }

    public function test_structural_routes_are_gone(): void
    {
        $this->actingAsAdmin();
        $step = AiOnboardingStep::query()->where('key', 'location')->firstOrFail();

        $this->postJson('/api/admin/ai-onboarding/steps', [
            'key' => 'new_step',
            'kind' => AiOnboardingStepKind::HardcodedMessage->value,
        ])->assertStatus(405);

        $this->deleteJson("/api/admin/ai-onboarding/steps/{$step->id}")->assertStatus(405);
        $this->postJson('/api/admin/ai-onboarding/steps/reorder', ['order' => [$step->id]])->assertStatus(405);
        $this->postJson("/api/admin/ai-onboarding/steps/{$step->id}/reset")->assertNotFound();
        $this->postJson('/api/admin/ai-onboarding/reset-all')->assertNotFound();
    }

    public function test_non_admin_is_forbidden(): void
    {
        $this->getJson('/api/admin/ai-onboarding/steps')->assertUnauthorized();
    }

    public function test_admin_can_update_step_prompts(): void
    {
        $this->actingAsAdmin();
        $step = AiOnboardingStep::query()->where('key', 'base_data_display_name')->firstOrFail();

        $this->putJson("/api/admin/ai-onboarding/steps/{$step->id}", [
            'prompts' => [
                'ask' => [
                    'fa' => 'سلام، اسم خودت رو بگو 🌟',
                    'en' => 'Hey, what name should we use?',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.prompts.ask.fa', 'سلام، اسم خودت رو بگو 🌟');

        $step->refresh();
        $this->assertSame('سلام، اسم خودت رو بگو 🌟', $step->prompts['ask']['fa']);
    }

    public function test_admin_can_update_step_title(): void
    {
        $this->actingAsAdmin();
        $step = AiOnboardingStep::query()->where('key', 'location')->firstOrFail();

        $this->putJson("/api/admin/ai-onboarding/steps/{$step->id}", [
            'title' => [
                'fa' => 'شهر و کشور',
                'en' => 'City & country',
            ],
        ])->assertOk()
            ->assertJsonPath('data.title.fa', 'شهر و کشور')
            ->assertJsonPath('data.title.en', 'City & country');

        $step->refresh();
        $this->assertSame('شهر و کشور', $step->title['fa']);
        $this->assertSame('City & country', $step->title['en']);
    }

    public function test_admin_can_clear_step_title(): void
    {
        $this->actingAsAdmin();
        $step = AiOnboardingStep::query()->where('key', 'location')->firstOrFail();
        $step->update(['title' => ['fa' => 'مکان', 'en' => 'Location']]);

        $this->putJson("/api/admin/ai-onboarding/steps/{$step->id}", [
            'title' => ['fa' => '', 'en' => ''],
        ])->assertOk()
            ->assertJsonPath('data.title', null);

        $step->refresh();
        $this->assertNull($step->title);
    }

    public function test_seeded_steps_have_default_titles(): void
    {
        $step = AiOnboardingStep::query()->where('key', 'base_data_display_name')->firstOrFail();

        $this->assertSame('نام نمایشی', $step->title['fa'] ?? null);
        $this->assertSame('Display name', $step->title['en'] ?? null);
    }

    public function test_admin_cannot_change_enabled_or_sort_order_via_update(): void
    {
        $this->actingAsAdmin();
        $step = AiOnboardingStep::query()->where('key', 'location')->firstOrFail();
        $originalSort = $step->sort_order;

        $this->putJson("/api/admin/ai-onboarding/steps/{$step->id}", [
            'enabled' => false,
            'sort_order' => 9999,
        ])->assertOk();

        $step->refresh();
        $this->assertTrue($step->enabled);
        $this->assertSame($originalSort, $step->sort_order);
    }

    public function test_get_system_prompts_returns_defaults_when_unset(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/ai-onboarding/system-prompts')
            ->assertOk()
            ->assertJsonPath('location.is_default', true)
            ->assertJsonStructure(['location' => ['value', 'is_default', 'default', 'placeholders']]);

        $placeholderKeys = collect($response->json('location.placeholders'))->pluck('key')->all();
        $this->assertSame(
            ['locale', 'user_country', 'iran_provinces_hint', 'location_catalog', 'iran_cities_catalog'],
            $placeholderKeys,
        );
        $this->assertStringContainsString('location extractor', strtolower((string) $response->json('location.default')));
        $this->assertStringNotContainsString('ready_to_complete', (string) $response->json('location.default'));
    }

    public function test_update_system_prompts_persists(): void
    {
        $this->actingAsAdmin();

        $this->putJson('/api/admin/ai-onboarding/system-prompts', [
            'location' => 'Custom location system prompt {{locale}}',
        ])->assertOk()
            ->assertJsonPath('location.is_default', false)
            ->assertJsonPath('location.value', 'Custom location system prompt {{locale}}');
    }

    public function test_preview_renders_template_with_sample(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/admin/ai-onboarding/preview', [
            'step_key' => 'match_preview',
            'locale' => 'fa',
            'field' => 'estimate',
            'sample_estimate' => 120,
        ])->assertOk()
            ->assertJsonPath('preview_mode', 'copy')
            ->assertJsonPath('field', 'estimate');
    }

    public function test_defaults_endpoint_includes_steps_and_system_prompts(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/ai-onboarding/defaults')->assertOk();
        $keys = collect($response->json('steps'))->pluck('key')->all();

        $this->assertSame(array_column(OnboardingStepDefaults::defaultSteps(), 'key'), $keys);
        $this->assertArrayHasKey('system_prompts', $response->json());
        $this->assertArrayHasKey('placeholder_guide', $response->json());
        $this->assertArrayHasKey('extract_self_soft', $response->json('system_prompts'));
        $this->assertArrayHasKey('extract_desired_appearance', $response->json('system_prompts'));
        $this->assertArrayHasKey('extract_desired_soft', $response->json('system_prompts'));
        $this->assertArrayNotHasKey('extract_tags', $response->json('system_prompts'));

        $softKeys = collect($response->json('placeholder_guide.system_prompts.extract_self_soft'))
            ->pluck('key')
            ->all();
        $this->assertContains('catalog', $softKeys);
        $this->assertContains('target_per_type', $softKeys);

        $appearanceKeys = collect($response->json('placeholder_guide.system_prompts.extract_desired_appearance'))
            ->pluck('key')
            ->all();
        $this->assertContains('appearance_groups', $appearanceKeys);
        $this->assertContains('partner_gender', $appearanceKeys);
        $this->assertContains('match_preview', $appearanceKeys);
    }

    public function test_admin_can_update_tag_step_types(): void
    {
        $this->actingAsAdmin();
        $step = AiOnboardingStep::query()->where('key', 'self_tags_life_values')->firstOrFail();

        $this->putJson("/api/admin/ai-onboarding/steps/{$step->id}", [
            'tag_types' => [TagType::Interests->value, TagType::Values->value],
            'assignment_type' => TagAssignmentType::Self->value,
        ])->assertOk()
            ->assertJsonPath('data.tag_types.1', TagType::Values->value);
    }

    public function test_admin_settings_onboarding_group_accepts_new_keys(): void
    {
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'onboarding' => [
                ProductSettingKey::AiOnboardingPhotoSkippable->value => true,
                ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => false,
            ],
        ])->assertOk();

        $settings = app(ProductSettingsService::class);
        $this->assertTrue((bool) $settings->get(ProductSettingKey::AiOnboardingPhotoSkippable));
        $this->assertFalse((bool) $settings->get(ProductSettingKey::AiOnboardingPhotoAnalysisEnabled));
    }

    public function test_admin_can_save_tag_collection_ask_prompt_and_min_required(): void
    {
        $this->actingAsAdmin();
        $step = AiOnboardingStep::query()->where('key', 'desired_tags_appearance')->firstOrFail();

        $this->putJson("/api/admin/ai-onboarding/steps/{$step->id}", [
            'prompts' => [
                'ask' => ['fa' => 'سوال تست', 'en' => 'Test ask'],
            ],
            'extraction_config' => [
                'min_required' => 2,
                'auto_advance' => true,
            ],
        ])->assertOk()
            ->assertJsonPath('data.prompts.ask.fa', 'سوال تست')
            ->assertJsonPath('data.extraction_config.min_required', 2)
            ->assertJsonPath('data.extraction_config.auto_advance', true);
    }

    public function test_preview_tag_collection_uses_static_ask_copy(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/admin/ai-onboarding/preview', [
            'step_key' => 'desired_tags_appearance',
            'locale' => 'fa',
        ])->assertOk()
            ->assertJsonPath('preview_mode', 'copy')
            ->assertJsonPath('field', 'ask')
            ->assertJsonPath('kind', AiOnboardingStepKind::TagCollection->value);
    }

    public function test_system_prompts_endpoint_excludes_tag_message(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/ai-onboarding/system-prompts')->assertOk();
        $payload = $response->json();
        $this->assertArrayNotHasKey('tag_message', $payload);
        $this->assertArrayNotHasKey('behavior_synthesis', $payload);
        $this->assertArrayHasKey('location', $payload);
        $this->assertArrayNotHasKey('extract_tags', $payload);
        $this->assertArrayHasKey('extract_self_soft', $payload);
        $this->assertArrayHasKey('extract_desired_appearance', $payload);
        $this->assertArrayHasKey('extract_desired_soft', $payload);
    }
}
