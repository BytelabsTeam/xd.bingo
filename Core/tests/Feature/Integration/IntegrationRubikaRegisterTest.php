<?php

namespace Tests\Feature\Integration;

use App\Enums\Platform;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationRubikaRegisterTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_first_request_registers_rubika_user(): void
    {
        $response = $this->getJson('/api/account/me', $this->rubikaHeaders('rubika-100'));

        $response->assertOk();
        $this->assertGreaterThan(0, (int) $response->json('id'));

        $user = User::query()->find($response->json('id'));
        $this->assertNotNull($user);

        $this->assertDatabaseHas('user_platforms', [
            'platform' => Platform::Rubika->value,
            'external_user_id' => 'rubika-100',
        ]);
    }

    public function test_rubika_register_sets_active_platform(): void
    {
        $response = $this->putJson('/api/account/active-platform', [
            'platform' => Platform::Rubika->value,
        ], $this->rubikaHeaders('rubika-200'));

        $response->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $response->json('id'),
            'active_platform' => Platform::Rubika->value,
        ]);
    }
}
