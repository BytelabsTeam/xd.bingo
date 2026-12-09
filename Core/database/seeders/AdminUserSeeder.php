<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('NAHSENAS_ADMIN_EMAIL', 'admin@nahsenas.local');
        // $password = env('NAHSENAS_ADMIN_PASSWORD', 'password');

        // PK
        $phone = '+989350539376';
        User::query()->updateOrCreate(
            ['phone' => $phone],
            [
                'display_name' => 'PK (Admin)',
                'is_admin' => true,
                'onboarding_completed' => true,
                'account_status' => AccountStatus::Active,
            ],
        );

        // Aref
        $phone = '+989917888125';
        User::query()->updateOrCreate(
            ['phone' => $phone],
            [
                'display_name' => 'Aref (Admin)',
                'is_admin' => true,
                'onboarding_completed' => true,
                'account_status' => AccountStatus::Active,
            ],
        );

        // Hamid
        $phone = '+989963204889';
        User::query()->updateOrCreate(
            ['phone' => $phone],
            [
                'display_name' => 'Hamid (Admin)',
                'is_admin' => true,
                'onboarding_completed' => true,
                'account_status' => AccountStatus::Active,
            ],
        );

        // MRSTY
        $phone = '+989301312783';
        User::query()->updateOrCreate(
            ['phone' => $phone],
            [
                'display_name' => 'MRSTY (Admin)',
                'is_admin' => true,
                'onboarding_completed' => true,
                'account_status' => AccountStatus::Active,
            ],
        );
    }
}
