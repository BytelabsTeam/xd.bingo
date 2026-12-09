<?php

namespace Tests\Feature\Admin;

use App\Models\User;

class AdminAnalyticsTest extends AdminTestCase
{
    public function test_overview_returns_expected_shape(): void
    {
        User::factory()->count(3)->create(['is_admin' => false]);
        $this->actingAsAdmin();

        $this->getJson('/api/admin/analytics/overview')
            ->assertOk()
            ->assertJsonStructure([
                'members' => [
                    'total',
                    'verified_count',
                    'verified_percent',
                    'onboarding_completed',
                    'onboarding_incomplete',
                    'by_platform',
                ],
                'engagement' => ['active_sessions', 'messages_today'],
                'economy' => ['last_30_days'],
            ])
            ->assertJsonPath('members.total', 3);
    }
}
