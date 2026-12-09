<?php

namespace Tests\Feature;

use App\Models\PhoneVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PhoneAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '09121234567';

    private const NORMALIZED_PHONE = '+989121234567';

    public function test_send_code_returns_expiry_and_debug_code_in_local(): void
    {
        $this->app['env'] = 'local';

        $response = $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['expires_at', 'retry_after_seconds', 'debug_code']);

        $this->assertDatabaseHas('phone_verifications', [
            'phone' => self::NORMALIZED_PHONE,
        ]);
    }

    public function test_send_code_does_not_include_debug_code_in_production_without_mock(): void
    {
        $this->app['env'] = 'production';
        config(['nahsenas.otp_mock' => false]);

        $response = $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ]);

        $response->assertOk()
            ->assertJsonMissing(['debug_code']);
    }

    public function test_send_code_includes_debug_code_in_production_when_otp_mock_enabled(): void
    {
        $this->app['env'] = 'production';
        config(['nahsenas.otp_mock' => true]);

        $response = $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['expires_at', 'retry_after_seconds', 'debug_code'])
            ->assertJsonMissing(['auto_verify']);
    }

    public function test_send_code_sets_auto_verify_for_admin_when_otp_mock_enabled(): void
    {
        $this->app['env'] = 'production';
        config(['nahsenas.otp_mock' => true]);

        User::factory()->create([
            'phone' => self::NORMALIZED_PHONE,
            'is_admin' => true,
        ]);

        $response = $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['expires_at', 'retry_after_seconds', 'debug_code', 'auto_verify'])
            ->assertJson(['auto_verify' => true]);
    }

    public function test_send_code_does_not_auto_verify_non_admin_when_otp_mock_enabled(): void
    {
        $this->app['env'] = 'production';
        config(['nahsenas.otp_mock' => true]);

        User::factory()->create([
            'phone' => self::NORMALIZED_PHONE,
            'is_admin' => false,
        ]);

        $response = $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['expires_at', 'retry_after_seconds', 'debug_code'])
            ->assertJsonMissing(['auto_verify']);
    }

    public function test_resend_same_phone_before_expiry_keeps_expires_at(): void
    {
        $first = $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ])->assertOk();

        $second = $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ])->assertOk();

        $this->assertSame($first->json('expires_at'), $second->json('expires_at'));
        $this->assertSame(1, PhoneVerification::query()->count());
    }

    public function test_resend_after_expiry_generates_new_code(): void
    {
        $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ])->assertOk();

        $verification = PhoneVerification::query()->first();
        $verification->update(['expires_at' => now()->subSecond()]);

        $oldHash = $verification->code_hash;

        $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ])->assertOk();

        $newVerification = PhoneVerification::query()->first();
        $this->assertNotSame($oldHash, $newVerification->code_hash);
    }

    public function test_verify_existing_user_returns_token(): void
    {
        User::factory()->create([
            'phone' => self::NORMALIZED_PHONE,
            'display_name' => 'Existing User',
        ]);

        $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ])->assertOk();

        $code = Cache::get('phone_otp_plain:'.self::NORMALIZED_PHONE);
        $this->assertNotNull($code);

        $response = $this->postJson('/api/auth/phone/verify-code', [
            'phone' => self::PHONE,
            'code' => $code,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'member' => ['id', 'display_name']])
            ->assertJsonMissing(['is_new_user']);
    }

    public function test_verify_existing_user_with_legacy_local_phone_format(): void
    {
        User::factory()->create([
            'phone' => self::PHONE,
            'display_name' => 'Legacy User',
        ]);

        $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ])->assertOk();

        $code = Cache::get('phone_otp_plain:'.self::NORMALIZED_PHONE);
        $this->assertNotNull($code);

        $response = $this->postJson('/api/auth/phone/verify-code', [
            'phone' => self::PHONE,
            'code' => $code,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'member' => ['id', 'display_name']])
            ->assertJsonMissing(['is_new_user']);

        $this->assertDatabaseHas('users', [
            'display_name' => 'Legacy User',
            'phone' => self::NORMALIZED_PHONE,
        ]);
    }

    public function test_verify_existing_user_linked_via_web_platform_external_id(): void
    {
        $user = User::factory()->create([
            'phone' => null,
            'display_name' => 'Platform Linked User',
        ]);

        $user->platforms()->create([
            'platform' => 'Web',
            'external_user_id' => self::PHONE,
            'platform_metadata' => [],
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ])->assertOk();

        $code = Cache::get('phone_otp_plain:'.self::NORMALIZED_PHONE);

        $response = $this->postJson('/api/auth/phone/verify-code', [
            'phone' => self::PHONE,
            'code' => $code,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'member' => ['id', 'display_name']])
            ->assertJsonMissing(['is_new_user']);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => self::NORMALIZED_PHONE,
        ]);
    }

    public function test_verify_new_user_then_register(): void
    {
        $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ])->assertOk();

        $code = Cache::get('phone_otp_plain:'.self::NORMALIZED_PHONE);

        $verify = $this->postJson('/api/auth/phone/verify-code', [
            'phone' => self::PHONE,
            'code' => $code,
        ]);

        $verify->assertOk()
            ->assertJson([
                'is_new_user' => true,
            ])
            ->assertJsonStructure(['registration_token']);

        $register = $this->postJson('/api/auth/phone/register', [
            'registration_token' => $verify->json('registration_token'),
            'display_name' => 'NewUser',
            'gender' => 'Male',
            'birth_date' => '1996-04-15',
        ]);

        $register->assertOk()
            ->assertJsonStructure(['token', 'member']);

        $this->assertDatabaseHas('users', [
            'phone' => self::NORMALIZED_PHONE,
            'display_name' => 'NewUser',
            'gender' => 'Male',
        ]);

        $this->assertDatabaseHas('user_platforms', [
            'platform' => 'Web',
            'external_user_id' => self::NORMALIZED_PHONE,
        ]);
    }

    public function test_register_rejects_display_name_shorter_than_three_characters(): void
    {
        $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ])->assertOk();

        $code = Cache::get('phone_otp_plain:'.self::NORMALIZED_PHONE);

        $verify = $this->postJson('/api/auth/phone/verify-code', [
            'phone' => self::PHONE,
            'code' => $code,
        ])->assertOk();

        $this->postJson('/api/auth/phone/register', [
            'registration_token' => $verify->json('registration_token'),
            'display_name' => 'Ab',
            'gender' => 'Male',
            'birth_date' => '1996-04-15',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['display_name']);

        $this->assertDatabaseMissing('users', [
            'phone' => self::NORMALIZED_PHONE,
        ]);
    }

    public function test_verify_rejects_invalid_code(): void
    {
        $this->postJson('/api/auth/phone/send-code', [
            'phone' => self::PHONE,
        ])->assertOk();

        $response = $this->postJson('/api/auth/phone/verify-code', [
            'phone' => self::PHONE,
            'code' => '00000',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    public function test_send_code_rejects_invalid_phone(): void
    {
        $response = $this->postJson('/api/auth/phone/send-code', [
            'phone' => '12345',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);
    }
}
