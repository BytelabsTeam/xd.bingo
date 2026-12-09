<?php

namespace Tests\Feature\Profile;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Enums\ProductSettingKey;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PrimaryFaceGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);
    }

    private function memberWithoutPrimaryFace(): User
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
            'has_face_in_profile' => false,
        ]);

        UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => 'profile-photos/secondary.jpg',
            'sort_order' => 0,
            'is_primary' => false,
            'face_detected' => false,
        ]);

        return $user;
    }

    private function memberWithPrimaryFace(): User
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'has_face_in_profile' => true,
        ]);

        UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => 'profile-photos/primary.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);

        return $user;
    }

    public function test_like_requires_primary_face(): void
    {
        $actor = $this->memberWithoutPrimaryFace();
        $target = $this->memberWithPrimaryFace();
        Sanctum::actingAs($actor);

        $this->postJson('/api/likes', ['user_id' => $target->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ProfilePrimaryFaceRequired->value);
    }

    public function test_profile_view_requires_primary_face(): void
    {
        $actor = $this->memberWithoutPrimaryFace();
        $target = $this->memberWithPrimaryFace();
        Sanctum::actingAs($actor);

        $this->postJson('/api/profile-views', ['user_id' => $target->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ProfilePrimaryFaceRequired->value);
    }

    public function test_chat_inbox_requires_primary_face(): void
    {
        $actor = $this->memberWithoutPrimaryFace();
        Sanctum::actingAs($actor);

        $this->getJson('/api/chat/sessions')
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ProfilePrimaryFaceRequired->value);
    }

    public function test_random_match_join_requires_primary_face(): void
    {
        $actor = $this->memberWithoutPrimaryFace();
        Sanctum::actingAs($actor);

        $this->postJson('/api/random-match/join', [])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ProfilePrimaryFaceRequired->value);
    }

    public function test_discovery_browse_allowed_without_primary_face(): void
    {
        $actor = $this->memberWithoutPrimaryFace();
        Sanctum::actingAs($actor);

        $this->getJson('/api/discovery/list')
            ->assertOk();
    }

    public function test_like_succeeds_with_primary_face(): void
    {
        $actor = $this->memberWithPrimaryFace();
        $actor->update(['gender' => Gender::Male]);
        $target = $this->memberWithPrimaryFace();
        Sanctum::actingAs($actor);

        $response = $this->postJson('/api/likes', ['user_id' => $target->id]);
        $this->assertNotSame(
            ApiErrorCode::ProfilePrimaryFaceRequired->value,
            $response->json('code'),
        );
    }
}
