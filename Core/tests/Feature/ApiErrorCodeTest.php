<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiErrorCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_member_request_returns_error_code(): void
    {
        $this->getJson('/api/account/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', ApiErrorCode::AuthUnauthenticated->value);
    }

    public function test_safety_self_block_returns_error_code(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/safety/blocks', ['blocked_user_id' => $user->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::SafetyCannotBlockSelf->value);
    }

    public function test_chat_request_self_returns_error_code(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/chat-requests', ['target_user_id' => $user->id])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ChatRequestSelf->value);
    }

    public function test_validation_errors_respect_accept_language(): void
    {
        $this->postJson('/api/auth/phone/send-code', ['phone' => 'invalid'], [
            'Accept-Language' => 'fa',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', __('validation.iranian_mobile', [], 'fa'));
    }
}
