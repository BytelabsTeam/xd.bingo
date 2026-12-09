<?php

namespace Tests\Feature;

use App\Enums\AiOnboardingSessionKind;
use App\Enums\AiOnboardingSessionStatus;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\AiOnboardingSession;
use App\Models\OwnTag;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Support\ApiErrorCode;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class AiOnboardingFullRestartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class]);
        Storage::fake('public');
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();
    }

    public function test_beta_member_can_full_restart(): void
    {
        $user = $this->completedPrivilegedUser(isBeta: true, isAdmin: false);
        $this->assertGreaterThan(0, $user->profilePhotos()->count());
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/full-restart', [], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('onboarding_completed', false)
            ->assertJsonPath('session_id', null)
            ->assertJsonPath('status', null);

        $user->refresh();
        $this->assertFalse((bool) $user->onboarding_completed);
        $this->assertNull($user->self_text);
        $this->assertNull($user->desired_text);
        $this->assertNull($user->display_name);
        $this->assertNull($user->gender);
        $this->assertNull($user->looking_for);
        $this->assertNull($user->birth_date);
        $this->assertNull($user->province_id);
        $this->assertNull($user->city_id);
        $this->assertNull($user->height);
        $this->assertNull($user->bio);
        $this->assertFalse((bool) $user->profile_completed);
        $this->assertNull($user->profile_completion_version);
        $this->assertNull($user->onboarding_tag_restart_used_at);
        $this->assertNull($user->avatar_path);
        $this->assertSame('self_serve_privileged', $user->admin_forced_reonboarding_reason);
        $this->assertSame($user->id, $user->admin_forced_reonboarding_by_id);
        $this->assertSame(0, $user->profilePhotos()->count());
        $this->assertSame(0, $user->tags()->count());
        $this->assertFalse($user->ownTags()->exists());

        $remainingSources = DB::table('tag_user')
            ->where('user_id', $user->id)
            ->pluck('source')
            ->unique()
            ->values()
            ->all();
        $this->assertSame([], $remainingSources);

        $this->assertFalse(
            AiOnboardingSession::query()
                ->where('user_id', $user->id)
                ->where('status', AiOnboardingSessionStatus::InProgress)
                ->exists(),
        );
    }

    public function test_full_restart_then_start_creates_initial_session(): void
    {
        $user = $this->completedPrivilegedUser(isBeta: true, isAdmin: false);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/full-restart')->assertOk();

        $user->refresh()->update([
            'display_name' => 'After Wizard',
            'gender' => 'Male',
            'birth_date' => '1995-01-01',
        ]);

        Sanctum::actingAs($user->fresh());

        $this->postJson('/api/ai-onboarding/start', [], ['Accept-Language' => 'fa'])
            ->assertOk()
            ->assertJsonPath('session_kind', AiOnboardingSessionKind::Initial->value)
            ->assertJsonPath('onboarding_completed', false);

        $session = AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->where('status', AiOnboardingSessionStatus::InProgress)
            ->latest('id')
            ->first();

        $this->assertNotNull($session);
        $this->assertSame(AiOnboardingSessionKind::Initial, $session->kind);
    }

    public function test_admin_member_can_full_restart(): void
    {
        $user = $this->completedPrivilegedUser(isBeta: false, isAdmin: true);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/full-restart')
            ->assertOk()
            ->assertJsonPath('session_id', null)
            ->assertJsonPath('onboarding_completed', false);

        $user->refresh();
        $this->assertFalse((bool) $user->onboarding_completed);
        $this->assertSame($user->id, $user->admin_forced_reonboarding_by_id);
    }

    public function test_normal_member_is_forbidden(): void
    {
        $user = $this->completedPrivilegedUser(isBeta: false, isAdmin: false);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/full-restart')
            ->assertStatus(403)
            ->assertJsonPath('code', ApiErrorCode::OnboardingFullRestartForbidden->value);

        $user->refresh();
        $this->assertTrue((bool) $user->onboarding_completed);
    }

    public function test_requires_completed_onboarding(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => false,
            'is_beta' => true,
            'is_admin' => false,
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/full-restart')
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::OnboardingForcedReonboardingNotCompleted->value);
    }

    public function test_second_full_restart_after_complete_is_allowed(): void
    {
        $user = $this->completedPrivilegedUser(isBeta: true, isAdmin: false);
        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/full-restart')->assertOk();

        $user->refresh()->update([
            'onboarding_completed' => true,
            'self_text' => 'New self',
            'desired_text' => 'New desired',
        ]);

        Sanctum::actingAs($user->fresh());

        $this->postJson('/api/ai-onboarding/full-restart')
            ->assertOk()
            ->assertJsonPath('session_id', null);

        $user->refresh();
        $this->assertFalse((bool) $user->onboarding_completed);
        $this->assertNull($user->self_text);
    }

    public function test_account_me_exposes_is_beta(): void
    {
        $user = $this->completedPrivilegedUser(isBeta: true, isAdmin: false);
        Sanctum::actingAs($user);

        $this->getJson('/api/account/me')
            ->assertOk()
            ->assertJsonPath('is_beta', true)
            ->assertJsonPath('is_admin', false);
    }

    private function completedPrivilegedUser(bool $isBeta, bool $isAdmin): User
    {
        $user = User::factory()->create([
            'display_name' => 'Privileged User',
            'onboarding_completed' => true,
            'self_text' => 'Old self text',
            'desired_text' => 'Old desired text',
            'height' => 175,
            'bio' => 'Old bio',
            'profile_completed' => true,
            'profile_completion_version' => 1,
            'onboarding_tag_restart_used_at' => now(),
            'is_beta' => $isBeta,
            'is_admin' => $isAdmin,
        ]);
        $user = AiOnboardingTestSupport::seedLocation($user);
        $user = AiOnboardingTestSupport::fulfillRequirements($user);

        $aiTag = Tag::query()->firstOrCreate(
            ['name_normalized' => 'personality-full-restart', 'type' => TagType::Personality],
            ['name' => 'Personality Full Restart'],
        );
        $ownCatalog = $this->makeOwnTag('Own Full Restart Tag', TagType::Interests);

        $user->tags()->syncWithoutDetaching([
            $aiTag->id => [
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => TagSource::AiOnboarding->value,
            ],
            $ownCatalog->id => [
                'assignment_type' => TagAssignmentType::Self->value,
                'source' => TagSource::UserOwn->value,
            ],
        ]);

        if (! $user->profilePhotos()->where('is_primary', true)->exists()) {
            UserProfilePhoto::query()->create([
                'user_id' => $user->id,
                'storage_path' => 'profile-photos/full-restart-test.jpg',
                'sort_order' => 0,
                'is_primary' => true,
                'face_detected' => true,
            ]);
        }

        return $user->fresh(['tags', 'ownTags', 'profilePhotos']);
    }

    private function makeOwnTag(string $name, TagType $category): OwnTag
    {
        return \Tests\Support\CatalogTag::make($name, $category);
    }
}
