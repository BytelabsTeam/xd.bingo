<?php

namespace Tests\Feature\Admin;

use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserProfilePhoto;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;

class AdminOnboardingTagRestartTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class]);
    }

    public function test_admin_restart_does_not_consume_self_serve_quota(): void
    {
        $member = $this->completedUserWithTags();
        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/restart-onboarding-tags")
            ->assertOk();

        $member->refresh();
        $this->assertFalse((bool) $member->onboarding_completed);
        $this->assertNull($member->onboarding_tag_restart_used_at);
    }

    public function test_admin_allow_restores_self_serve_quota(): void
    {
        $member = $this->completedUserWithTags();
        $member->update(['onboarding_tag_restart_used_at' => now()]);

        $this->actingAsAdmin();
        $this->postJson("/api/admin/members/{$member->id}/allow-onboarding-tag-restart")
            ->assertOk()
            ->assertJsonPath('onboarding.onboarding_tag_restart_used_at', null);

        Sanctum::actingAs($member->fresh());
        $this->postJson('/api/ai-onboarding/restart')->assertOk();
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
