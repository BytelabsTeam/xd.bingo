<?php

namespace Tests\Feature;

use App\Enums\AiOnboardingSessionStatus;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Enums\TagAssignmentType;
use App\Models\AiOnboardingSession;
use App\Models\AiOnboardingStep;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Ai\Onboarding\OnboardingTagAssignmentService;
use App\Services\Tags\TagResolutionService;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class AiOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class]);
        Storage::fake('public');
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();
    }

    public function test_start_creates_session_with_persian_opening(): void
    {
        $user = User::factory()->create(['display_name' => 'علی']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start', [], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('status', AiOnboardingSessionStatus::InProgress->value)
            ->assertJsonStructure(['messages', 'missing_requirements', 'ai_provider'])
            ->assertJsonPath('messages.0.content', 'کدوم شهر زندگی می‌کنی؟ (اگه خارج از ایران هستی، کشورت رو هم بگو)')
            ->assertJsonPath('last_reply', 'کدوم شهر زندگی می‌کنی؟ (اگه خارج از ایران هستی، کشورت رو هم بگو)');
    }

    public function test_display_name_phase_requires_valid_persian_or_english_letters(): void
    {
        app(\App\Services\Settings\ProductSettingsService::class)->setMany([
            \App\Enums\ProductSettingKey::AiOnboardingFixedQuestions->value => [
                'display_name',
                'gender',
                'province_id',
                'city_id',
            ],
        ]);

        $user = User::factory()->create([
            'display_name' => null,
            'gender' => null,
            'birth_date' => null,
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start', [], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('conversation_phase', 'base_data_display_name');

        $rejectedShort = $this->postJson('/api/ai-onboarding/messages', ['message' => 'Ab'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertNull($user->fresh()->display_name);
        $this->assertSame('base_data_display_name', $rejectedShort['conversation_phase'] ?? null);
        $this->assertStringContainsString('۳', (string) ($rejectedShort['last_reply'] ?? ''));

        $rejectedCharset = $this->postJson('/api/ai-onboarding/messages', ['message' => 'Ali Reza'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertNull($user->fresh()->display_name);
        $this->assertSame('base_data_display_name', $rejectedCharset['conversation_phase'] ?? null);
        $this->assertStringContainsString('فارسی', (string) ($rejectedCharset['last_reply'] ?? ''));

        $this->postJson('/api/ai-onboarding/messages', ['message' => 'Ada'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('conversation_phase', 'base_data_gender');

        $this->assertSame('Ada', $user->fresh()->display_name);
    }

    public function test_message_flow_resolves_city_after_confirmation(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran',
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city',
            'sort_order' => 1,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])
            ->assertOk()
            ->assertJsonPath('awaiting_location_confirmation', true)
            ->assertJsonPath('quick_replies', ['yes', 'no']);

        $user->refresh();
        $this->assertNull($user->city_id);

        $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'])
            ->assertOk()
            ->assertJsonPath('awaiting_location_confirmation', false);

        $user->refresh();
        $this->assertNotNull($user->city_id);
        $this->assertNotNull($user->province_id);
    }

    public function test_location_confirm_yes_returns_next_question_in_last_reply(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-yes-last-reply-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-yes-last-reply-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();

        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $expectedAsk = \App\Services\Ai\Onboarding\Support\OnboardingStepDefaults::defaultTagBlockAskPrompts()['self_tags_life_values']['fa'];
        $this->assertNotEmpty($afterYes['last_reply'] ?? null, 'Expected next-step question in last_reply after location confirm');
        $this->assertSame($expectedAsk, $afterYes['last_reply'] ?? null);
        $this->assertNotEmpty($afterYes['pending_replies'] ?? [], 'Expected next-step question in pending_replies after location confirm');
        $this->assertNull($afterYes['pending_location'] ?? null);
    }

    public function test_tag_collection_phase_has_no_preset_choice_options(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-choice-opts-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-choice-opts-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        // Skip optional post-location باشه ack if present.
        if (($afterYes['quick_replies'] ?? []) === ['ok']) {
            $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'باشه'], ['Accept-Language' => 'fa'])
                ->assertOk()
                ->json();
        }

        $this->assertSame('self_tags_life_values', $afterYes['conversation_phase'] ?? null);
        $this->assertArrayNotHasKey('choice_options', $afterYes);

        $afterAnswer = $this->postJson('/api/ai-onboarding/messages', [
            'message' => 'آدم اجتماعی و پرانرژی‌ام و صبح‌ها زود بیدار می‌شم',
        ], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertNotSame('self_tags_life_values', $afterAnswer['conversation_phase'] ?? null);
    }

    public function test_tag_collection_rejects_bashe_ack_and_keeps_phase(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-bashe-reject-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-bashe-reject-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        if (($afterYes['quick_replies'] ?? []) === ['ok']) {
            $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'باشه'], ['Accept-Language' => 'fa'])
                ->assertOk()
                ->json();
        }

        $this->assertSame('self_tags_life_values', $afterYes['conversation_phase'] ?? null);

        $rejected = $this->postJson('/api/ai-onboarding/messages', ['message' => 'باشه'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertSame(
            'self_tags_life_values',
            $rejected['conversation_phase'] ?? null,
            'باشه must not advance the tag step',
        );
        $this->assertArrayNotHasKey('choice_options', $rejected);
        $this->assertStringContainsString('باشه', (string) ($rejected['last_reply'] ?? ''));

        $afterFreeText = $this->postJson('/api/ai-onboarding/messages', [
            'message' => 'آروم و شنونده‌ام و اهل ورزش روزانه',
        ], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertNotSame('self_tags_life_values', $afterFreeText['conversation_phase'] ?? null);
    }

    public function test_tehran_message_includes_confirmation_in_pending_replies(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-pending-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-pending-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $afterCity = $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('awaiting_location_confirmation', true)
            ->json();

        $pending = $afterCity['pending_replies'] ?? [];
        $this->assertNotEmpty($pending, 'Expected location confirmation in pending_replies');
        $this->assertStringContainsString('درسته؟', (string) ($afterCity['last_reply'] ?? ''));
        $this->assertStringContainsString('درسته؟', (string) end($pending));
    }

    public function test_location_confirm_yes_includes_hardcoded_and_tag_in_pending_replies(): void
    {
        AiOnboardingTestSupport::enablePostLocationHardcoded([
            'hardcoded_messages' => [
                [
                    'content_fa' => 'بریم سراغ خودت! آماده‌ای؟',
                    'content_en' => 'Let\'s talk about you — ready?',
                ],
            ],
            'extraction_config' => ['auto_advance' => true],
        ]);

        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-hardcoded-pending-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-hardcoded-pending-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();

        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $pending = $afterYes['pending_replies'] ?? [];
        $this->assertNotEmpty($pending, 'Expected hardcoded and/or tag ask in pending_replies after location confirm');
        $encoded = json_encode($pending, JSON_UNESCAPED_UNICODE);
        $this->assertTrue(
            str_contains($encoded, 'آماده‌ای')
            || str_starts_with((string) ($afterYes['conversation_phase'] ?? ''), 'self_tags_')
            || str_starts_with((string) ($afterYes['conversation_phase'] ?? ''), 'desired_tags_'),
            'Expected conversion hardcoded copy and/or first tag ask in pending_replies',
        );
        $this->assertNotEmpty($afterYes['last_reply'] ?? null);
    }

    public function test_location_confirmation_no_restarts_location_loop(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-loop-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-loop-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();

        $this->postJson('/api/ai-onboarding/messages', ['message' => 'خیر'])
            ->assertOk()
            ->assertJsonPath('awaiting_location_confirmation', false);

        $user->refresh();
        $this->assertNull($user->city_id);
    }

    public function test_complete_blocked_without_face_photo(): void
    {
        $user = User::factory()->create();
        AiOnboardingTestSupport::fulfillRequirements($user);
        UserProfilePhoto::query()->where('user_id', $user->id)->update(['face_detected' => false]);

        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/complete')->assertUnprocessable();
    }

    public function test_status_exposes_log_ai_provider(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $this->getJson('/api/ai-onboarding/status')
            ->assertOk()
            ->assertJsonPath('ai_provider', 'log');
    }

    public function test_location_response_includes_geocoding_debug_outside_production(): void
    {
        app(\App\Services\Settings\ProductSettingsService::class)->setMany([
            \App\Enums\ProductSettingKey::LocationGeocodingDebug->value => true,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'London'])
            ->assertOk()
            ->json();

        $this->assertIsArray($response['geocoding_debug'] ?? null);
        $this->assertNotEmpty($response['geocoding_debug']);
        $stages = array_column($response['geocoding_debug'], 'stage');
        $this->assertContains('catalog_miss', $stages);
    }

    public function test_geocoding_debug_hidden_when_setting_off(): void
    {
        app(\App\Services\Settings\ProductSettingsService::class)->setMany([
            \App\Enums\ProductSettingKey::LocationGeocodingDebug->value => false,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'London'])
            ->assertOk()
            ->json();

        $this->assertNull($response['geocoding_debug'] ?? null);
    }

    public function test_log_provider_assigns_tags_after_location_confirm(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-log-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-log-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);
        AiOnboardingTestSupport::seedMockCatalogTags();

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'])->assertOk();
        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'خیلی اجتماعی و اهل ورزش'])
            ->assertOk()
            ->json();

        $this->assertSame('desired_tags_appearance', $response['conversation_phase'] ?? null);

        $user->refresh();
        $this->assertSame(
            0,
            $user->tags()->wherePivot('assignment_type', TagAssignmentType::Self->value)->count(),
        );

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update([
            'hardcoded_progress' => AiOnboardingTestSupport::answeredTagBlockProgress(),
        ]);
        app(\App\Services\Ai\Onboarding\OnboardingCollectableTagExtractionCoordinator::class)
            ->runExtraction($user->fresh(), $session->fresh(), 'fa');

        $user->refresh();
        $this->assertGreaterThanOrEqual(
            1,
            $user->tags()->wherePivot('assignment_type', TagAssignmentType::Self->value)->count(),
        );
    }

    public function test_upload_photo_accepts_no_face_without_setting_primary(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $response = $this->postJson('/api/ai-onboarding/photos', [
            'photo' => UploadedFile::fake()->image('no_face.jpg'),
            'is_primary' => true,
        ])->assertOk()
            ->json();

        $this->assertCount(1, $response['photos'] ?? []);
        $this->assertSame([], $response['rejected'] ?? []);
        $this->assertFalse($response['photos'][0]['is_primary'] ?? true);
        $this->assertFalse($response['photos'][0]['face_detected'] ?? true);
        $this->assertFalse($response['status']['primary_face_ready'] ?? true);
        $this->assertSame(0, $user->profilePhotos()->where('is_primary', true)->count());
    }

    public function test_upload_photos_batch_accepts_all_and_auto_primaries_first_face(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $response = $this->postJson('/api/ai-onboarding/photos', [
            'photos' => [
                UploadedFile::fake()->image('face.jpg'),
                UploadedFile::fake()->image('no_face.jpg'),
                UploadedFile::fake()->image('face_two.jpg'),
            ],
            'is_primary' => true,
        ])->assertOk()
            ->json();

        $this->assertCount(3, $response['photos'] ?? []);
        $this->assertSame([], $response['rejected'] ?? []);
        $this->assertTrue($response['photos'][0]['is_primary'] ?? false);
        $this->assertFalse($response['photos'][1]['is_primary'] ?? true);
        $this->assertFalse($response['photos'][2]['is_primary'] ?? true);
        $this->assertSame(3, $user->profilePhotos()->count());
        $this->assertTrue((bool) $user->profilePhotos()->where('is_primary', true)->first()?->face_detected);
    }

    public function test_upload_photos_batch_applies_is_primary_to_first_face(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $response = $this->postJson('/api/ai-onboarding/photos', [
            'photos' => [
                UploadedFile::fake()->image('no_face_lead.jpg'),
                UploadedFile::fake()->image('face.jpg'),
                UploadedFile::fake()->image('face_two.jpg'),
            ],
            'is_primary' => true,
        ])->assertOk()
            ->json();

        $this->assertCount(3, $response['photos'] ?? []);
        $this->assertSame([], $response['rejected'] ?? []);
        $this->assertFalse($response['photos'][0]['is_primary'] ?? true);
        $this->assertTrue($response['photos'][1]['is_primary'] ?? false);
        $this->assertSame(3, $user->profilePhotos()->count());
        $this->assertTrue((bool) $user->profilePhotos()->where('is_primary', true)->first()?->face_detected);
    }

    public function test_upload_photos_batch_accepts_all_when_every_photo_has_face(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $response = $this->postJson('/api/ai-onboarding/photos', [
            'photos' => [
                UploadedFile::fake()->image('face_a.jpg'),
                UploadedFile::fake()->image('face_b.jpg'),
            ],
            'is_primary' => true,
        ])->assertOk()
            ->assertJsonCount(2, 'photos')
            ->json();

        $this->assertSame([], $response['rejected'] ?? null);
        $this->assertTrue($response['photos'][0]['face_detected']);
        $this->assertTrue($response['photos'][1]['face_detected']);
        $this->assertSame(2, $user->profilePhotos()->count());
    }

    public function test_upload_photo_analyzes_synchronously(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $response = $this->postJson('/api/ai-onboarding/photos', [
            'photo' => UploadedFile::fake()->image('face.jpg'),
            'is_primary' => true,
        ])->assertOk()
            ->assertJsonPath('photos.0.is_primary', true)
            ->assertJsonPath('photos.0.analysis_pending', false)
            ->json();

        $this->assertTrue($response['photos'][0]['face_detected']);

        $userMessages = array_values(array_filter(
            $response['status']['messages'] ?? [],
            fn (array $message) => ($message['role'] ?? '') === 'user' && ($message['content_type'] ?? '') === 'image',
        ));
        $this->assertNotEmpty($userMessages);
        $this->assertNotEmpty($userMessages[0]['photo_url'] ?? null);
    }

    public function test_irrelevant_answer_does_not_assign_tags(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran',
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city',
            'sort_order' => 1,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'])->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'میخوام بگامت'])
            ->assertOk();

        $user->refresh();
        $this->assertSame(0, $user->tags()->count());
    }

    public function test_location_confirmation_yes_resumes_self_tag_questions(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-resume-test',
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-resume-test',
            'sort_order' => 1,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertNotNull($user->fresh()->city_id);
        $this->assertFalse($afterYes['awaiting_location_confirmation'] ?? true);
        $lastMessage = end($afterYes['messages']);
        $this->assertNotSame('عالی! بریم ادامه بدیم.', $lastMessage['content'] ?? '');
        $this->assertNotEmpty($lastMessage['content'] ?? '');
        $this->assertNotEmpty($afterYes['last_reply'] ?? '');
        $phase = $afterYes['conversation_phase'] ?? null;
        $this->assertTrue(
            str_starts_with((string) $phase, 'desired_tags_') || str_starts_with((string) $phase, 'self_tags_'),
            "Expected a tag phase after location confirm, got: {$phase}",
        );

        $expectedAsk = \App\Services\Ai\Onboarding\Support\OnboardingStepDefaults::defaultTagBlockAskPrompts()['self_tags_life_values']['fa'];
        $this->assertSame($expectedAsk, $afterYes['last_reply']);
        $this->assertContains($expectedAsk, $afterYes['pending_replies'] ?? []);
    }

    public function test_location_confirm_uses_static_tag_ask(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-static-ask-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-static-ask-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $expectedAsk = \App\Services\Ai\Onboarding\Support\OnboardingStepDefaults::defaultTagBlockAskPrompts()['self_tags_life_values']['fa'];
        $this->assertSame($expectedAsk, $afterYes['last_reply'] ?? null);
        $this->assertSame('self_tags_life_values', $afterYes['conversation_phase'] ?? null);
    }

    public function test_last_desired_tag_answer_emits_photo_intro(): void
    {
        $user = User::factory()->create();
        AiOnboardingTestSupport::seedLocation($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        // desired_1 + self_3 + desired_2 + desired_3
        foreach (range(1, 4) as $i) {
            $response = $this->postJson('/api/ai-onboarding/messages', ['message' => "answer {$i}"], ['Accept-Language' => 'fa'])
                ->assertOk()
                ->json();
        }

        $this->assertSame('photo', $response['conversation_phase'] ?? null);
        $pending = $response['pending_replies'] ?? [];
        $this->assertNotEmpty($pending, 'Expected photo intro in pending_replies');
        $this->assertStringContainsString('عکس', (string) end($pending));
    }

    public function test_location_confirm_emits_hardcoded_opening_when_next_step_is_hardcoded(): void
    {
        AiOnboardingTestSupport::enablePostLocationHardcoded([
            'hardcoded_messages' => [
                [
                    'content_fa' => 'بریم سراغ خودت! آماده‌ای؟',
                    'content_en' => 'Let\'s talk about you — ready?',
                ],
            ],
            'extraction_config' => ['auto_advance' => true],
        ]);

        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-hardcoded-after-loc-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-hardcoded-after-loc-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();

        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertNotEmpty($afterYes['last_reply'] ?? null, 'Expected hardcoded/tag opening after location confirm');
        $this->assertNotEmpty($afterYes['pending_replies'] ?? [], 'Expected pending_replies after location confirm');
        $this->assertStringContainsString('بله', json_encode($afterYes['messages'], JSON_UNESCAPED_UNICODE));
        $this->assertTrue(
            str_contains((string) ($afterYes['last_reply'] ?? ''), 'آماده‌ای')
            || str_starts_with((string) ($afterYes['conversation_phase'] ?? ''), 'self_tags_')
            || str_starts_with((string) ($afterYes['conversation_phase'] ?? ''), 'desired_tags_')
            || str_starts_with((string) ($afterYes['conversation_phase'] ?? ''), 'hardcoded:')
            || str_contains(json_encode($afterYes['pending_replies'] ?? [], JSON_UNESCAPED_UNICODE), 'آماده‌ای'),
            'Expected conversion hardcoded copy and/or first tag ask',
        );

        $afterStatus = $this->getJson('/api/ai-onboarding/status', ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $lastStatusMessage = end($afterStatus['messages']);
        $this->assertNotEmpty(
            $lastStatusMessage['content'] ?? null,
            'GET /status should retain transcript after location confirm',
        );
        $this->assertTrue(
            str_contains((string) ($lastStatusMessage['content'] ?? ''), 'آماده‌ای')
            || str_starts_with((string) ($afterStatus['conversation_phase'] ?? ''), 'self_tags_')
            || str_starts_with((string) ($afterStatus['conversation_phase'] ?? ''), 'desired_tags_')
            || str_starts_with((string) ($afterStatus['conversation_phase'] ?? ''), 'hardcoded:'),
            'GET /status should reflect hardcoded or tag phase after location confirm',
        );
    }

    public function test_bashe_after_location_confirm_does_not_reconfirm_city_with_stale_auth_cache(): void
    {
        AiOnboardingTestSupport::enablePostLocationHardcoded([
            'hardcoded_messages' => [
                [
                    'content_fa' => 'بعدش می‌خوام یکم حرف بزنیم. بگو باشه تا بریم سراغش.',
                    'content_en' => 'Next I want a short chat. Say okay to continue.',
                ],
            ],
            'extraction_config' => ['auto_advance' => false, 'quick_replies' => ['ok']],
                    ]);

        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-bashe-stale-auth-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-bashe-stale-auth-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['display_name' => 'سارا']);
        $token = $user->createToken('api')->plainTextToken;
        $headers = [
            'Authorization' => 'Bearer '.$token,
            'Accept-Language' => 'fa',
        ];

        $authUserCache = app(\App\Services\Auth\MemberAuthUserCache::class);
        Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();

        $this->postJson('/api/ai-onboarding/start', [], $headers)->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'], $headers)
            ->assertOk()
            ->assertJsonPath('awaiting_location_confirmation', true);

        // Warm auth cache with pre-city attributes (the bug: apply wrote DB but left this stale).
        $user->refresh();
        $this->assertNull($user->city_id);
        $authUserCache->put($user);

        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], $headers)
            ->assertOk()
            ->json();

        $user->refresh();
        $this->assertNotNull($user->city_id);
        $this->assertNull(
            $authUserCache->get($user->id),
            'Location apply must invalidate MemberAuthUserCache so the next turn does not see city_id=null',
        );
        $this->assertStringContainsString('باشه', (string) ($afterYes['last_reply'] ?? ''));
        $this->assertFalse((bool) ($afterYes['awaiting_location_confirmation'] ?? true));
        $this->assertSame(['ok'], $afterYes['quick_replies'] ?? null);

        // Simulate a client that still holds a stale auth snapshot from before city apply.
        $staleAttrs = $user->getAttributes();
        $staleAttrs['city_id'] = null;
        $staleAttrs['province_id'] = null;
        $stale = new User;
        $stale->forceFill($staleAttrs);
        $stale->exists = true;
        $authUserCache->put($stale);

        $afterBashe = $this->postJson('/api/ai-onboarding/messages', ['message' => 'باشه'], $headers)
            ->assertOk()
            ->json();

        $encoded = json_encode($afterBashe['pending_replies'] ?? [], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString(
            'درسته؟',
            $encoded.'|'.(string) ($afterBashe['last_reply'] ?? ''),
            'باشه must not re-emit location confirmation when city was already applied',
        );
        $this->assertFalse((bool) ($afterBashe['awaiting_location_confirmation'] ?? true));
        $this->assertSame([], $afterBashe['quick_replies'] ?? null);
        $this->assertTrue(
            str_starts_with((string) ($afterBashe['conversation_phase'] ?? ''), 'self_tags_')
            || str_starts_with((string) ($afterBashe['conversation_phase'] ?? ''), 'hardcoded:')
            || str_starts_with((string) ($afterBashe['conversation_phase'] ?? ''), 'desired_tags_'),
            'Expected to advance past location after باشه, got: '.($afterBashe['conversation_phase'] ?? 'null'),
        );
    }

    public function test_location_confirm_yes_opens_hardcoded_when_progress_next_index_is_stale(): void
    {
        AiOnboardingTestSupport::enablePostLocationHardcoded([
            'hardcoded_messages' => [
                [
                    'content_fa' => 'بریم سراغ خودت! آماده‌ای؟',
                    'content_en' => 'Let\'s talk about you — ready?',
                ],
            ],
            'extraction_config' => ['auto_advance' => true],
        ]);

        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-stale-progress-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-stale-progress-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update([
            'hardcoded_progress' => [
                'startConversionAfterLocation' => [
                    'next_index' => 1,
                    'answers' => [],
                    'completed' => false,
                ],
            ],
        ]);

        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertNotEmpty($afterYes['pending_replies'] ?? [], 'Expected hardcoded/tag opening after stale progress reset');
        $this->assertNotEmpty($afterYes['last_reply'] ?? null);
    }

    public function test_location_confirm_yes_uses_live_hardcoded_copy_when_snapshot_rows_are_blank(): void
    {
        AiOnboardingTestSupport::enablePostLocationHardcoded([
            'hardcoded_messages' => [
                [
                    'content_fa' => 'بریم سراغ خودت! آماده‌ای؟',
                    'content_en' => 'Let\'s talk about you — ready?',
                ],
            ],
            'extraction_config' => ['auto_advance' => true],
        ]);

        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-blank-snapshot-'.uniqid(),
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-blank-snapshot-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create(['display_name' => 'سارا']);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $snapshot = app(\App\Services\Ai\Onboarding\OnboardingStepRegistry::class)->mergedSteps();
        foreach ($snapshot as &$step) {
            if (($step['key'] ?? null) === 'startConversionAfterLocation') {
                $step['hardcoded_messages'] = [
                    ['content_fa' => '', 'content_en' => ''],
                ];
            }
        }
        unset($step);
        $session->update(['steps_snapshot' => $snapshot]);

        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertStringContainsString('بله', json_encode($afterYes['messages'], JSON_UNESCAPED_UNICODE));
        $this->assertNotEmpty($afterYes['pending_replies'] ?? [], 'Expected live hardcoded copy after blank snapshot rows');
        $this->assertTrue(
            str_contains(json_encode($afterYes['pending_replies'] ?? [], JSON_UNESCAPED_UNICODE), 'آماده‌ای')
            || str_contains((string) ($afterYes['last_reply'] ?? ''), 'آماده‌ای'),
            'Expected live hardcoded copy after blank snapshot rows',
        );
    }

    public function test_location_confirm_yes_routes_when_pending_cleared_but_confirm_question_pending(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-pending-cleared-'.uniqid(),
            'sort_order' => 1,
        ]);
        $city = City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-pending-cleared-'.uniqid(),
            'sort_order' => 1,
        ]);

        $user = User::factory()->create([
            'display_name' => 'سارا',
            'city_id' => $city->id,
            'province_id' => $province->id,
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update([
            'messages' => [
                ['role' => 'assistant', 'content' => 'کدوم شهر زندگی میکنی؟ (اگر خارج از ایران هستی، کشور رو هم بگو)'],
                ['role' => 'user', 'content' => 'تهران'],
                ['role' => 'assistant', 'content' => '📍 شهر شما تهران، تهران درسته؟'],
            ],
            'pending_location' => null,
            'hardcoded_progress' => [
                'startConversionAfterLocation' => ['next_index' => 1],
            ],
            'missing_requirements' => app(\App\Services\Ai\AiOnboardingRequirementsService::class)
                ->computeMissingRequirements($user, $session),
        ]);

        $afterYes = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertStringContainsString('بله', json_encode($afterYes['messages'], JSON_UNESCAPED_UNICODE));
        $this->assertNotEmpty(
            $afterYes['pending_replies'] ?? [],
            'Expected transcript-diff pending_replies even when pending_location was cleared early',
        );
        $this->assertNotEmpty($afterYes['last_reply'] ?? null);
    }

    public function test_personality_answer_after_location_confirm_advances_without_repeating_question(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-personality-test',
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-personality-test',
            'sort_order' => 1,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'], ['Accept-Language' => 'fa'])->assertOk();

        $afterPersonality = $this->postJson('/api/ai-onboarding/messages', ['message' => 'حرف میزنم'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $lastMessage = end($afterPersonality['messages']);
        $this->assertNotEmpty($lastMessage['content'] ?? '');
        // Phase should still be a self-tag phase (block covers multiple types, not just Habits).
        $phase = $afterPersonality['conversation_phase'] ?? null;
        $this->assertTrue(
            str_starts_with((string) $phase, 'self_tags_')
            || str_starts_with((string) $phase, 'desired_tags_')
            || str_starts_with((string) $phase, 'hardcoded:'),
            "Expected a tag phase after first answer, got: {$phase}",
        );

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertTrue($session->hardcoded_progress['self_tags_life_values']['answered'] ?? false);
    }

    public function test_interleaved_tag_blocks_reach_photo_after_three_answers(): void
    {
        $user = User::factory()->create();
        AiOnboardingTestSupport::seedLocation($user);

        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();

        $after = null;
        // self_tags_life_values → desired_tags_appearance → desired_tags_preferences → photo
        foreach (range(1, 3) as $i) {
            $after = $this->postJson('/api/ai-onboarding/messages', ['message' => "tag block {$i} answer"], ['Accept-Language' => 'fa'])
                ->assertOk()
                ->json();
        }

        $this->assertSame('photo', $after['conversation_phase'] ?? null);
        $pendingReplies = array_values(array_filter(
            $after['pending_replies'] ?? [],
            fn (mixed $reply) => is_string($reply) && trim($reply) !== '',
        ));
        $this->assertNotEmpty($pendingReplies, 'Expected photo intro after final tag block');
    }

    public function test_nearby_match_estimate_not_shown_after_city_only(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-estimate-test',
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-estimate-test',
            'sort_order' => 1,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'])->assertOk();
        $afterCity = $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'])
            ->assertOk()
            ->json();

        $this->assertNull($afterCity['nearby_match_estimate'] ?? null);
    }

    public function test_location_confirmation_message_iran_format(): void
    {
        $country = Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-format-test',
            'sort_order' => 1,
        ]);
        City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-format-test',
            'sort_order' => 1,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'تهران'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $lastMessage = end($response['messages']);
        $this->assertStringContainsString('شهر شما تهران، تهران درسته؟', $lastMessage['content'] ?? '');
        $this->assertNotNull($response['pending_location'] ?? null);
        $this->assertSame('تهران', $response['pending_location']['city_name'] ?? null);
        $this->assertTrue($response['awaiting_location_confirmation'] ?? false);
        $this->assertStringContainsString('درسته؟', (string) ($response['last_reply'] ?? ''));
        $this->assertNotEmpty($response['pending_replies'] ?? []);
    }

    public function test_location_confirmation_message_abroad_format(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'London'], ['Accept-Language' => 'en'])
            ->assertOk()
            ->json();

        $lastMessage = end($response['messages']);
        $this->assertStringContainsString('Is your city United Kingdom, London?', $lastMessage['content'] ?? '');
    }

    public function test_location_confirm_creates_rows_for_mock_city_without_catalog(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'شیراز'])->assertOk();

        $this->postJson('/api/ai-onboarding/messages', ['message' => 'بله'])
            ->assertOk();

        $user->refresh();
        $this->assertNotNull($user->city_id);
        $this->assertGreaterThan(0, $user->city_id);
        $this->assertDatabaseHas('countries', ['slug' => 'iran']);
        $this->assertDatabaseHas('cities', ['name' => 'شیراز']);
    }

    public function test_location_rejects_unverifiable_fake_city(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'داشاق آباد'], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->json();

        $this->assertFalse($response['awaiting_location_confirmation'] ?? true);
        $this->assertTrue(($response['pending_location'] ?? null) === null);
        $this->assertStringContainsString('پیدا', (string) ($response['last_reply'] ?? ''));
        $this->assertNull($user->fresh()->city_id);
        $this->assertDatabaseMissing('cities', ['name' => 'داشاق آباد']);
    }

    public function test_location_confirm_ignores_invalid_mock_ids_and_resolves_by_name(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'Berlin'])->assertOk();

        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update([
            'pending_location' => [
                'city_name' => 'Berlin',
                'province_name' => 'Berlin',
                'country_name' => 'Germany',
                'city_id' => 99999,
                'province_id' => 88888,
            ],
        ]);

        $this->postJson('/api/ai-onboarding/messages', ['message' => 'yes'])
            ->assertOk();

        $user->refresh();
        $this->assertNotNull($user->city_id);
        $this->assertNotSame(99999, $user->city_id);
        $this->assertDatabaseHas('countries', ['slug' => 'germany']);
        $this->assertDatabaseHas('cities', ['name' => 'Berlin']);
    }

    public function test_self_appearance_phase_active_when_step_enabled(): void
    {
        app(\App\Services\Settings\ProductSettingsService::class)->setMany([
            \App\Enums\ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);

        AiOnboardingStep::query()->where('key', 'self_appearance')->update(['enabled' => true]);
        AiOnboardingStep::query()->where('key', 'startConversionAfterLocation')->update(['enabled' => false]);
        app(\App\Services\Ai\Onboarding\OnboardingStepRegistry::class)->flushCache();

        $user = User::factory()->create(['display_name' => 'سارا']);
        AiOnboardingTestSupport::seedLocation($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();

        $this->assertSame('self_appearance', $status['conversation_phase'] ?? null);
        $this->assertIsArray($status['appearance_selection'] ?? null);
    }

    public function test_self_appearance_phase_active_when_photo_analysis_disabled(): void
    {
        app(\App\Services\Settings\ProductSettingsService::class)->setMany([
            \App\Enums\ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => false,
        ]);

        AiOnboardingStep::query()->where('key', 'self_appearance')->update(['enabled' => true]);
        AiOnboardingStep::query()->where('key', 'startConversionAfterLocation')->update(['enabled' => false]);
        app(\App\Services\Ai\Onboarding\OnboardingStepRegistry::class)->flushCache();

        $user = User::factory()->create(['display_name' => 'سارا']);
        AiOnboardingTestSupport::seedLocation($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();

        $this->assertSame('self_appearance', $status['conversation_phase'] ?? null);
        $this->assertIsArray($status['appearance_selection'] ?? null);
    }

    public function test_tag_resolution_assigns_catalog_only(): void
    {
        $user = User::factory()->create();
        $catalog = Tag::query()->create([
            'name' => 'برون‌گرا',
            'name_normalized' => 'برون‌گرا',
            'type' => TagType::Personality,
        ]);

        $service = app(TagResolutionService::class);
        $service->resolveAndAssign($user, [
            [
                'tag_id' => $catalog->id,
                'name' => 'خیلی اجتماعی',
                'type' => 'Personality',
                'assignment_type' => 'Self',
            ],
        ], TagSource::AiOnboarding);

        $user->refresh();
        $this->assertSame(1, $user->tags()->count());
        $this->assertTrue($user->tags()->whereKey($catalog->id)->exists());
        $this->assertFalse($user->tags()->where('name', 'خیلی اجتماعی')->exists());
        $this->assertFalse(\App\Models\Tag::query()->where('name', 'خیلی اجتماعی')->exists());
    }

    public function test_photo_phase_blocks_completion_until_face(): void
    {
        $user = User::factory()->create();
        AiOnboardingTestSupport::fulfillRequirements($user);
        UserProfilePhoto::query()->where('user_id', $user->id)->delete();
        $user->update(['avatar_path' => null]);

        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update(['hardcoded_progress' => \Tests\Support\AiOnboardingTestSupport::answeredTagBlockProgress()]);
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'ادامه'])->assertOk();

        $status = $this->getJson('/api/ai-onboarding/status')->assertOk()->json();
        $this->assertSame('photo', $status['conversation_phase'] ?? null);
        $this->postJson('/api/ai-onboarding/complete')->assertUnprocessable();
    }

    public function test_completion_marks_onboarding_complete(): void
    {
        $user = User::factory()->create(['display_name' => 'سارا']);
        AiOnboardingTestSupport::fulfillRequirements($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update(['hardcoded_progress' => \Tests\Support\AiOnboardingTestSupport::answeredTagBlockProgress()]);

        // Complete the match-preview step (empty candidate pool) before finishing onboarding.
        $this->postJson('/api/ai-onboarding/messages', ['message' => 'ادامه'], ['Accept-Language' => 'fa'])
            ->assertOk();

        $user->refresh();

        // Drain may auto-complete when all requirements are already fulfilled; only exercise
        // the explicit complete() + bootstrap invalidation path when still mid-onboarding.
        if (! $user->onboarding_completed) {
            Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();
            app(\App\Services\Miniapp\MiniappBootstrapCacheInvalidator::class)
                ->refreshProfileAndBootstrap($user->fresh());
            $staleBootstrap = app(\App\Services\Miniapp\MiniappBootstrapResponseCache::class)->get((int) $user->id);
            $this->assertNotNull($staleBootstrap);
            $this->assertFalse((bool) ($staleBootstrap['profile']['onboarding_completed'] ?? true));

            $response = $this->postJson('/api/ai-onboarding/complete', [], ['Accept-Language' => 'fa'])
                ->assertOk()
                ->json();

            $this->assertTrue($response['onboarding_completed'] ?? false);
            $user->refresh();
        }

        $this->assertTrue($user->onboarding_completed);

        $warmedBootstrap = app(\App\Services\Miniapp\MiniappBootstrapResponseCache::class)->get((int) $user->id);
        if ($warmedBootstrap === null) {
            app(\App\Services\Miniapp\MiniappBootstrapCacheInvalidator::class)
                ->refreshProfileAndBootstrap($user->fresh());
            $warmedBootstrap = app(\App\Services\Miniapp\MiniappBootstrapResponseCache::class)->get((int) $user->id);
        }
        $this->assertNotNull($warmedBootstrap);
        $this->assertTrue((bool) ($warmedBootstrap['profile']['onboarding_completed'] ?? false));
        $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('profile.onboarding_completed', true);
    }

    public function test_nearby_match_estimate_set_when_all_tags_collected(): void
    {
        $user = User::factory()->create();
        AiOnboardingTestSupport::fulfillRequirements($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update(['hardcoded_progress' => \Tests\Support\AiOnboardingTestSupport::answeredTagBlockProgress()]);

        $response = $this->postJson('/api/ai-onboarding/messages', ['message' => 'تموم شد'])
            ->assertOk();

        $estimate = $response->json('nearby_match_estimate');
        $this->assertNotNull($estimate);
        $this->assertGreaterThanOrEqual(100, $estimate);
        $this->assertLessThanOrEqual(2000, $estimate);
    }

    public function test_desired_tags_assigned_even_when_ai_omits_assignment_type(): void
    {
        $user = User::factory()->create();
        AiOnboardingTestSupport::seedMockCatalogTags();

        $service = app(OnboardingTagAssignmentService::class);
        $normalized = $service->normalizeTagsForPhases(
            [
                // assignment_type intentionally omitted — phase token must force Desired
                ['name' => 'Mock Appearance', 'type' => TagType::Appearance->value],
            ],
            ['desired_tags_Appearance'],
        );
        $service->applyExtractedTags($user, $normalized);

        $this->assertGreaterThanOrEqual(
            1,
            $user->fresh()->tags()
                ->wherePivot('assignment_type', TagAssignmentType::Desired->value)
                ->where('type', TagType::Appearance)
                ->count(),
        );
    }

    public function test_desired_appearance_saved_when_extraction_omits_assignment_type(): void
    {
        $user = User::factory()->create();

        Tag::query()->create([
            'name' => 'استایل اسپرت',
            'name_normalized' => mb_strtolower('استایل اسپرت'),
            'type' => TagType::Appearance,
            'is_active' => true,
        ]);
        Tag::query()->create([
            'name' => 'اهل صداقت',
            'name_normalized' => mb_strtolower('اهل صداقت'),
            'type' => TagType::Values,
            'is_active' => true,
        ]);

        $service = app(OnboardingTagAssignmentService::class);
        $normalized = $service->normalizeTagsForPhases(
            [
                ['name' => 'استایل اسپرت', 'type' => TagType::Appearance->value],
                [
                    'name' => 'اهل صداقت',
                    'type' => TagType::Values->value,
                    'assignment_type' => TagAssignmentType::Self->value,
                ],
            ],
            ['desired_tags_Appearance', 'desired_tags_Values'],
        );
        $service->applyExtractedTags($user, $normalized);

        $user->refresh();

        $this->assertTrue($user->tags()
            ->wherePivot('assignment_type', TagAssignmentType::Desired->value)
            ->where('type', TagType::Appearance)
            ->where('name', 'استایل اسپرت')
            ->exists());

        $this->assertTrue($user->tags()
            ->wherePivot('assignment_type', TagAssignmentType::Desired->value)
            ->where('type', TagType::Values)
            ->where('name', 'اهل صداقت')
            ->exists());
    }
}
