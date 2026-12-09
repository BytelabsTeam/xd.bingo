<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileDisplayNameValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_update_rejects_display_name_shorter_than_three_characters(): void
    {
        $user = User::factory()->create(['display_name' => 'Legacy']);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', ['display_name' => 'Ab'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['display_name']);

        $this->putJson('/api/profile', ['display_name' => '  Ab  '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['display_name']);

        $this->assertSame('Legacy', $user->fresh()->display_name);
    }

    public function test_profile_update_rejects_display_name_with_spaces_digits_or_symbols(): void
    {
        $user = User::factory()->create(['display_name' => 'Legacy']);
        Sanctum::actingAs($user);

        foreach (['Ali Reza', 'Ali.', 'Ali123', 'علی!', 'اسم.', 'Ada_'] as $invalid) {
            $this->putJson('/api/profile', ['display_name' => $invalid])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['display_name']);
        }

        $this->assertSame('Legacy', $user->fresh()->display_name);
    }

    public function test_profile_update_accepts_persian_or_english_letter_names(): void
    {
        $user = User::factory()->create(['display_name' => 'Legacy']);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', ['display_name' => '  Ada  '])
            ->assertOk()
            ->assertJsonPath('display_name', 'Ada');

        $this->assertSame('Ada', $user->fresh()->display_name);

        $this->putJson('/api/profile', ['display_name' => 'سارا'])
            ->assertOk()
            ->assertJsonPath('display_name', 'سارا');

        $this->assertSame('سارا', $user->fresh()->display_name);
    }

    public function test_profile_update_without_display_name_leaves_existing_short_name(): void
    {
        $user = User::factory()->create(['display_name' => 'Ab', 'bio' => 'old']);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', ['bio' => 'updated bio'])
            ->assertOk()
            ->assertJsonPath('display_name', 'Ab')
            ->assertJsonPath('bio', 'updated bio');

        $this->assertSame('Ab', $user->fresh()->display_name);
    }
}
