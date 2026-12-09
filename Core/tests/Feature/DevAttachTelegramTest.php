<?php

namespace Tests\Feature;

use App\Enums\Platform;
use App\Models\User;
use App\Models\UserPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DevAttachTelegramTest extends TestCase
{
    use RefreshDatabase;

    public function test_attaches_random_telegram_id_to_web_user(): void
    {
        $user = User::factory()
            ->withPlatform(Platform::Web, 'seed-web-attach-1')
            ->withWallet()
            ->create(['onboarding_completed' => true]);

        $response = $this->postJson('/api/dev/attach-telegram', [
            'user_id' => $user->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('member.id', $user->id)
            ->assertJsonPath('member.onboarding_completed', true);

        $externalUserId = (string) $response->json('external_user_id');
        $this->assertNotSame('', $externalUserId);
        $this->assertMatchesRegularExpression('/^\d{10}$/', $externalUserId);

        $this->assertDatabaseHas('user_platforms', [
            'user_id' => $user->id,
            'platform' => Platform::Telegram->value,
            'external_user_id' => $externalUserId,
        ]);

        $this->assertSame(Platform::Telegram, $user->fresh()->active_platform);
    }

    public function test_second_call_reuses_existing_telegram_link(): void
    {
        $user = User::factory()
            ->withPlatform(Platform::Web, 'seed-web-attach-2')
            ->withWallet()
            ->create(['onboarding_completed' => true]);

        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Telegram,
            'external_user_id' => '555666777',
            'platform_metadata' => [],
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $first = $this->postJson('/api/dev/attach-telegram', ['user_id' => $user->id]);
        $second = $this->postJson('/api/dev/attach-telegram', ['user_id' => $user->id]);

        $first->assertOk()->assertJsonPath('external_user_id', '555666777');
        $second->assertOk()->assertJsonPath('external_user_id', '555666777');

        $this->assertSame(
            1,
            UserPlatform::query()
                ->where('user_id', $user->id)
                ->where('platform', Platform::Telegram)
                ->count(),
        );
    }

    public function test_missing_user_returns_404(): void
    {
        $this->postJson('/api/dev/attach-telegram', ['user_id' => 999999])
            ->assertNotFound();
    }

    public function test_user_id_is_required(): void
    {
        $this->postJson('/api/dev/attach-telegram', [])
            ->assertStatus(422);
    }
}
