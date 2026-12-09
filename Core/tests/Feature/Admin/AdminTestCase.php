<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

abstract class AdminTestCase extends TestCase
{
    use RefreshDatabase;

    protected function createAdmin(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'admin@test.local',
            'password' => Hash::make('secret'),
            'is_admin' => true,
            'account_status' => AccountStatus::Active,
        ], $attributes));
    }

    protected function actingAsAdmin(?User $admin = null): User
    {
        $admin ??= $this->createAdmin();
        Sanctum::actingAs($admin);

        return $admin;
    }
}
