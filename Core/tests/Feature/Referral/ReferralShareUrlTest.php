<?php

namespace Tests\Feature\Referral;

use App\Enums\Platform;
use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReferralShareUrlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_referral_code_returns_share_urls_from_templates(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::ReferralShareUrlTemplates->value],
            ['value' => ['v' => [
                'Web' => '{app_url}/invite/{code}',
                'Telegram' => 'https://t.me/TestBot?start=ref_{code}',
                'Bale' => '',
                'Rubika' => '',
            ]], 'updated_at' => now()],
        );
        \Illuminate\Support\Facades\Cache::forget('product_settings:all');

        $user = User::factory()->create(['active_platform' => Platform::Telegram]);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/referral/code')->assertOk();

        $code = $user->referral_code;
        $response->assertJsonPath('referral_code', $code);
        $response->assertJsonPath('share_urls.Web', url('/invite/'.$code));
        $response->assertJsonPath('share_urls.Telegram', 'https://t.me/TestBot?start=ref_'.$code);
        $response->assertJsonMissingPath('share_urls.Bale');
        $response->assertJsonPath('share_url', 'https://t.me/TestBot?start=ref_'.$code);
    }

    public function test_share_url_falls_back_to_web_when_active_platform_template_empty(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::ReferralShareUrlTemplates->value],
            ['value' => ['v' => [
                'Web' => '{app_url}/invite/{code}',
                'Telegram' => '',
                'Bale' => '',
                'Rubika' => '',
            ]], 'updated_at' => now()],
        );
        \Illuminate\Support\Facades\Cache::forget('product_settings:all');

        $user = User::factory()->create(['active_platform' => Platform::Bale]);
        Sanctum::actingAs($user);

        $code = $user->referral_code;

        $this->getJson('/api/referral/code')
            ->assertOk()
            ->assertJsonPath('share_url', url('/invite/'.$code))
            ->assertJsonPath('share_urls.Web', url('/invite/'.$code))
            ->assertJsonMissingPath('share_urls.Bale');
    }

    public function test_template_without_code_placeholder_is_omitted(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::ReferralShareUrlTemplates->value],
            ['value' => ['v' => [
                'Web' => '{app_url}/invite/{code}',
                'Telegram' => 'https://t.me/Bot',
                'Bale' => '',
                'Rubika' => '',
            ]], 'updated_at' => now()],
        );
        \Illuminate\Support\Facades\Cache::forget('product_settings:all');

        Sanctum::actingAs(User::factory()->create(['active_platform' => Platform::Telegram]));

        $this->getJson('/api/referral/code')
            ->assertOk()
            ->assertJsonMissingPath('share_urls.Telegram');
    }
}
