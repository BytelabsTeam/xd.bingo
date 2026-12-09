<?php

namespace Tests\Feature\Database;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/**
 * Ensures OTP routes work against a DB built only from migration files (not a stale schema dump).
 */
class PhoneOtpMigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations(): void
    {
        $this->artisan('migrate:fresh', $this->migrateFreshUsing());
        $this->app[Kernel::class]->setArtisan(null);
    }

    public function test_send_code_persists_phone_verification_row(): void
    {
        $this->app['env'] = 'local';

        $this->postJson('/api/auth/phone/send-code', [
            'phone' => '09121234567',
        ])->assertOk();

        $this->assertDatabaseHas('phone_verifications', [
            'phone' => '+989121234567',
        ]);
    }
}
