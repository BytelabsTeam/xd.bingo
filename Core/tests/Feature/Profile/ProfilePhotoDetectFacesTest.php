<?php

namespace Tests\Feature\Profile;

use App\Enums\AccountStatus;
use App\Enums\ProductSettingKey;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\FaceDetection\FaceDetectorClient;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfilePhotoDetectFacesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Storage::fake('public');

        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => true,
        ]);
    }

    private function completedMember(): User
    {
        return User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
    }

    public function test_requires_authentication(): void
    {
        $this->postJson('/api/profile/photos/detect-faces', [
            'photos' => [UploadedFile::fake()->image('face.jpg')],
        ])
            ->assertUnauthorized()
            ->assertJsonPath('code', ApiErrorCode::AuthUnauthenticated->value);
    }

    public function test_validates_photos_required(): void
    {
        Sanctum::actingAs($this->completedMember());

        $this->postJson('/api/profile/photos/detect-faces', [])
            ->assertStatus(422);
    }

    public function test_rejects_more_than_thirty_photos(): void
    {
        Sanctum::actingAs($this->completedMember());

        $photos = [];
        for ($i = 0; $i < 31; $i++) {
            $photos[] = UploadedFile::fake()->image("face_{$i}.jpg");
        }

        $this->postJson('/api/profile/photos/detect-faces', [
            'photos' => $photos,
        ])->assertStatus(422);
    }

    public function test_returns_per_index_results_without_persisting(): void
    {
        $user = $this->completedMember();
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/photos/detect-faces', [
            'photos' => [
                UploadedFile::fake()->image('face.jpg'),
                UploadedFile::fake()->image('no_face.jpg'),
                UploadedFile::fake()->image('timeout.jpg'),
                UploadedFile::fake()->image('unavailable.jpg'),
            ],
        ])
            ->assertOk()
            ->assertJsonPath('results.0', ['index' => 0, 'face_detected' => true])
            ->assertJsonPath('results.1', ['index' => 1, 'face_detected' => false])
            ->assertJsonPath('results.2', [
                'index' => 2,
                'face_detected' => false,
                'error' => 'timeout',
            ])
            ->assertJsonPath('results.3', [
                'index' => 3,
                'face_detected' => false,
                'error' => 'detector_unavailable',
            ]);

        $this->assertSame(0, $user->profilePhotos()->count());
        $this->assertSame(0, UserProfilePhoto::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_gate_off_returns_all_true(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => false,
        ]);

        Sanctum::actingAs($this->completedMember());

        $this->postJson('/api/profile/photos/detect-faces', [
            'photos' => [
                UploadedFile::fake()->image('no_face.jpg'),
                UploadedFile::fake()->image('timeout.jpg'),
            ],
        ])
            ->assertOk()
            ->assertJsonPath('results.0.face_detected', true)
            ->assertJsonPath('results.1.face_detected', true)
            ->assertJsonMissingPath('results.0.error')
            ->assertJsonMissingPath('results.1.error');
    }

    public function test_soft_errors_via_real_client_http_fake(): void
    {
        $this->app->forgetInstance(FaceDetectorClient::class);
        $this->app->bind(FaceDetectorClient::class, FaceDetectorClient::class);

        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            if ($calls === 1) {
                return Http::response(['face_detected' => true, 'face_count' => 1], 200);
            }
            if ($calls === 2) {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            return Http::response('down', 503);
        });

        Sanctum::actingAs($this->completedMember());

        $this->postJson('/api/profile/photos/detect-faces', [
            'photos' => [
                UploadedFile::fake()->image('a.jpg'),
                UploadedFile::fake()->image('b.jpg'),
                UploadedFile::fake()->image('c.jpg'),
            ],
        ])
            ->assertOk()
            ->assertJsonPath('results.0.face_detected', true)
            ->assertJsonPath('results.1.error', 'timeout')
            ->assertJsonPath('results.2.error', 'detector_unavailable');

        $this->assertSame(0, UserProfilePhoto::query()->count());
    }

    public function test_accepts_batch_of_thirty(): void
    {
        Sanctum::actingAs($this->completedMember());

        $photos = [];
        for ($i = 0; $i < 30; $i++) {
            $photos[] = UploadedFile::fake()->image("face_{$i}.jpg");
        }

        $response = $this->postJson('/api/profile/photos/detect-faces', [
            'photos' => $photos,
        ])->assertOk();

        $this->assertCount(30, $response->json('results'));
        $this->assertTrue($response->json('results.29.face_detected'));
    }
}
