<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\AiOnboardingSession;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class PhotoMatchPreviewLoopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, AiOnboardingStepsSeeder::class]);
        Storage::fake('public');
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();
    }

    private function seedCandidate(string $name): User
    {
        $candidate = User::factory()->create([
            'display_name' => $name,
            'onboarding_completed' => true,
            'gender' => Gender::Female,
            'has_face_in_profile' => true,
        ]);
        $candidate->profilePhotos()->create([
            'storage_path' => "p/{$name}.jpg",
            'is_primary' => true,
            'face_detected' => true,
        ]);
        $tag = Tag::query()->firstOrCreate(
            ['name_normalized' => 'travel', 'type' => TagType::Lifestyle->value],
            ['name' => 'اهل سفر'],
        );
        $candidate->tags()->syncWithoutDetaching([
            $tag->id => ['assignment_type' => TagAssignmentType::Self->value, 'source' => TagSource::AiOnboarding->value],
        ]);

        return $candidate;
    }

    private function prepareUserReadyForPhoto(): User
    {
        $this->seedCandidate('A');
        $this->seedCandidate('B');
        $this->seedCandidate('C');

        $user = User::factory()->create(['display_name' => 'متین', 'gender' => Gender::Male]);
        AiOnboardingTestSupport::fulfillRequirements($user);
        $user->profilePhotos()->delete();
        $user->update(['avatar_path' => null, 'has_face_in_profile' => false]);
        $tag = Tag::query()->where('name_normalized', 'travel')->firstOrFail();
        $user->tags()->syncWithoutDetaching([
            $tag->id => ['assignment_type' => TagAssignmentType::Desired->value, 'source' => TagSource::AiOnboarding->value],
        ]);

        return $user->fresh();
    }

    public function test_no_face_upload_then_match_feedback_does_not_return_to_photo(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $user = $this->prepareUserReadyForPhoto();
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update(['hardcoded_progress' => AiOnboardingTestSupport::answeredTagBlockProgress()]);

        $before = $this->getJson('/api/ai-onboarding/status', ['Accept-Language' => 'fa'])->assertOk()->json();
        $this->assertSame('photo', $before['conversation_phase'] ?? null);

        $upload = $this->postJson('/api/ai-onboarding/photos', [
            'photo' => UploadedFile::fake()->image('no_face.jpg'),
            'is_primary' => true,
        ], ['Accept-Language' => 'fa'])->assertOk()->json();

        $status = $upload['status'] ?? [];
        $this->assertFalse($status['photos'][0]['face_detected'] ?? true);
        $this->assertFalse($status['primary_face_ready'] ?? true);
        $this->assertSame('match_preview', $status['conversation_phase'] ?? null, 'no-face upload must still advance to match_preview');
        $this->assertFalse($status['photo_step_active'] ?? true);
        $this->assertSame(1, $user->fresh()->profilePhotos()->count());

        $candidates = $status['match_preview']['candidates'] ?? [];
        $this->assertNotEmpty($candidates);

        $fb = $this->postJson('/api/ai-onboarding/match-feedback', [
            'candidate_id' => $candidates[0]['id'],
            'liked' => true,
            'reason' => 'خوبه',
        ], ['Accept-Language' => 'fa'])->assertOk()->json();

        $this->assertSame(
            'match_preview',
            $fb['conversation_phase'] ?? null,
            'after feedback with no-face gallery, phase must stay match_preview; got '.json_encode([
                'phase' => $fb['conversation_phase'] ?? null,
                'missing' => $fb['missing_requirements'] ?? null,
                'photo_step_active' => $fb['photo_step_active'] ?? null,
                'photos' => $fb['photos'] ?? null,
                'db_photos' => $user->fresh()->profilePhotos()->count(),
            ]),
        );
        $this->assertFalse($fb['photo_step_active'] ?? true);
        $this->assertNotContains('profile_photo', $fb['missing_requirements'] ?? []);
        $this->assertSame(1, $user->fresh()->profilePhotos()->count());

        // Status poll (what the SPA recovery path hits) must also stay on match_preview.
        $polled = $this->getJson('/api/ai-onboarding/status', ['Accept-Language' => 'fa'])->assertOk()->json();
        $this->assertSame('match_preview', $polled['conversation_phase'] ?? null);
        $this->assertFalse($polled['photo_step_active'] ?? true);
        $this->assertNotContains('profile_photo', $polled['missing_requirements'] ?? []);
    }

    public function test_upload_then_each_feedback_stays_on_match_preview_not_photo(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $user = $this->prepareUserReadyForPhoto();
        Sanctum::actingAs($user);
        $this->postJson('/api/ai-onboarding/start')->assertOk();
        $session = AiOnboardingSession::query()->where('user_id', $user->id)->latest('id')->firstOrFail();
        $session->update(['hardcoded_progress' => AiOnboardingTestSupport::answeredTagBlockProgress()]);

        $before = $this->getJson('/api/ai-onboarding/status', ['Accept-Language' => 'fa'])->assertOk()->json();
        $this->assertSame('photo', $before['conversation_phase'] ?? null);
        $this->assertTrue($before['photo_step_active'] ?? false);

        $upload = $this->postJson('/api/ai-onboarding/photos', [
            'photo' => UploadedFile::fake()->image('face.jpg'),
            'is_primary' => true,
        ], ['Accept-Language' => 'fa'])->assertOk()->json();

        $status = $upload['status'] ?? [];
        $this->assertSame('match_preview', $status['conversation_phase'] ?? null);
        $this->assertFalse($status['photo_step_active'] ?? true);

        $candidates = $status['match_preview']['candidates'] ?? [];
        $this->assertGreaterThanOrEqual(2, count($candidates));

        foreach (array_slice($candidates, 0, -1) as $i => $candidate) {
            $fb = $this->postJson('/api/ai-onboarding/match-feedback', [
                'candidate_id' => $candidate['id'],
                'liked' => true,
                'reason' => 'خوبه',
            ], ['Accept-Language' => 'fa'])->assertOk()->json();

            $this->assertSame('match_preview', $fb['conversation_phase'] ?? null, "feedback #{$i}");
            $this->assertFalse($fb['photo_step_active'] ?? true);
        }
    }
}
