<?php

namespace Tests\Feature;

use App\Enums\ProductSettingKey;
use App\Models\AiOnboardingSession;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\User;
use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class AiOnboardingSingleQuestionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        $this->seed(AiOnboardingStepsSeeder::class);
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();
    }

    public function test_code_defaults_mark_tag_blocks_single_question_only(): void
    {
        $asks = OnboardingStepDefaults::defaultTagBlockAskPrompts();
        $this->assertArrayHasKey('self_tags_life_values', $asks);
        $this->assertArrayHasKey('desired_tags_appearance', $asks);
        $this->assertArrayHasKey('desired_tags_preferences', $asks);

        foreach (OnboardingStepDefaults::defaultSteps() as $step) {
            if (($step['kind'] ?? '') !== 'tag_collection') {
                continue;
            }
            $this->assertTrue(
                (bool) ($step['single_question_only'] ?? false),
                "Expected single_question_only for {$step['key']}",
            );
        }
    }

    public function test_admin_step_resource_omits_single_question_only(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        Sanctum::actingAs($admin);

        $step = \App\Models\AiOnboardingStep::query()->where('key', 'location')->firstOrFail();

        $this->putJson("/api/admin/ai-onboarding/steps/{$step->id}", [
            'title' => ['fa' => 'مکان', 'en' => 'Location'],
        ])->assertOk()
            ->assertJsonMissingPath('data.single_question_only');
    }

    public function test_location_uses_confirmation_by_default(): void
    {
        $this->seedLocationCatalog();

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])
            ->assertOk()
            ->assertJsonPath('awaiting_location_confirmation', true);

        $user->refresh();
        $this->assertNull($user->city_id);
    }

    public function test_tag_block_advances_after_one_answer(): void
    {
        $this->seedLocationCatalog();

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'])->assertOk();

        $response = $this->postJson('/api/ai-onboarding/messages', [
            'message' => 'آدم اجتماعی و اهل ورزش هستم',
        ], ['Accept-Language' => 'fa'])->assertOk()->json();

        $this->assertSame('desired_tags_appearance', $response['conversation_phase'] ?? null);

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertTrue($session->hardcoded_progress['self_tags_life_values']['answered'] ?? false);
    }

    public function test_tag_block_advances_even_when_zero_tags_would_be_extracted(): void
    {
        $this->seedLocationCatalog();

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'])->assertOk();

        $response = $this->postJson('/api/ai-onboarding/messages', [
            'message' => 'پاسخ بدون تگ',
        ], ['Accept-Language' => 'fa'])->assertOk()->json();

        $this->assertSame('desired_tags_appearance', $response['conversation_phase'] ?? null);

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertTrue($session->hardcoded_progress['self_tags_life_values']['answered'] ?? false);
    }

    public function test_base_data_invalid_stays_when_single_question_disabled_in_code(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingFixedQuestions->value => [
                'gender',
                'birth_date',
                'province_id',
                'city_id',
            ],
        ]);

        $user = User::factory()->create([
            'display_name' => 'سارا',
            'gender' => null,
            'birth_date' => '2000-01-01',
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'invalid-gender'])
            ->assertOk()
            ->json();

        // base_data_gender remains single_question_only=true in code defaults → advances.
        $this->assertNotSame('base_data_gender', $response['conversation_phase'] ?? null);

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertTrue($session->hardcoded_progress['base_data_gender']['answered'] ?? false);
    }

    private function seedLocationCatalog(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-sq-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-sq-'.uniqid(),
            'sort_order' => 1,
        ]);
    }
}
