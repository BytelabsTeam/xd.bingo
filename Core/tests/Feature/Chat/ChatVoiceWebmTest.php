<?php

namespace Tests\Feature\Chat;

use App\Enums\MediaKind;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatVoiceWebmTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_upload_webm_voice_is_accepted(): void
    {
        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $response = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('voice.webm', 100, 'audio/webm'),
            'media_kind' => MediaKind::Voice->value,
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('media_kind', MediaKind::Voice->value);

        Storage::disk('local')->assertExists($response->json('media_ref'));
    }

    public function test_upload_webm_voice_with_codecs_is_accepted(): void
    {
        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $response = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('voice.webm', 100, 'audio/webm;codecs=opus'),
            'media_kind' => MediaKind::Voice->value,
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('media_kind', MediaKind::Voice->value);
    }

    public function test_upload_misdetected_video_webm_as_voice_is_accepted(): void
    {
        $user = User::factory()->create();
        
        Sanctum::actingAs($user);

        $response = $this->post('/api/chat/media', [
            'file' => UploadedFile::fake()->create('voice.webm', 100, 'video/webm'),
            'media_kind' => MediaKind::Voice->value,
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('media_kind', MediaKind::Voice->value);
    }
}
