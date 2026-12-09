<?php

namespace Tests\Feature\Discovery;

use App\Enums\ReportSource;
use App\Enums\ReportStatus;
use App\Models\UserReport;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithDiscoveryRanking;
use Tests\TestCase;

class DiscoveryReportTest extends TestCase
{
    use InteractsWithDiscoveryRanking;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_member_can_report_another_member(): void
    {
        $reporter = $this->makeDiscoveryViewer();
        $target = $this->makeDiscoveryCandidate();

        Sanctum::actingAs($reporter);

        $this->postJson('/api/discovery/report', [
            'reported_user_id' => $target->id,
            'reason' => 'اسپم',
        ])->assertCreated();

        $this->assertDatabaseHas('user_reports', [
            'reporter_id' => $reporter->id,
            'reported_user_id' => $target->id,
            'source' => ReportSource::Discovery->value,
            'reason' => 'اسپم',
            'status' => ReportStatus::Open->value,
        ]);
    }

    public function test_second_report_while_one_is_open_is_rejected(): void
    {
        $reporter = $this->makeDiscoveryViewer();
        $target = $this->makeDiscoveryCandidate();

        Sanctum::actingAs($reporter);

        $this->postJson('/api/discovery/report', [
            'reported_user_id' => $target->id,
            'reason' => 'اسپم',
        ])->assertCreated();

        $this->postJson('/api/discovery/report', [
            'reported_user_id' => $target->id,
            'reason' => 'جعلی',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::DiscoveryAlreadyReported->value);

        $this->assertSame(1, UserReport::query()
            ->where('reporter_id', $reporter->id)
            ->where('reported_user_id', $target->id)
            ->count());
    }

    public function test_report_is_allowed_again_after_admin_reviews_the_previous_one(): void
    {
        $reporter = $this->makeDiscoveryViewer();
        $target = $this->makeDiscoveryCandidate();

        Sanctum::actingAs($reporter);

        $this->postJson('/api/discovery/report', [
            'reported_user_id' => $target->id,
            'reason' => 'اسپم',
        ])->assertCreated();

        UserReport::query()
            ->where('reporter_id', $reporter->id)
            ->update(['status' => ReportStatus::Reviewed]);

        $this->postJson('/api/discovery/report', [
            'reported_user_id' => $target->id,
            'reason' => 'دوباره',
        ])->assertCreated();

        $this->assertSame(2, UserReport::query()
            ->where('reporter_id', $reporter->id)
            ->where('reported_user_id', $target->id)
            ->count());
    }

    public function test_other_members_open_report_does_not_block_a_new_reporter(): void
    {
        $target = $this->makeDiscoveryCandidate();
        $firstReporter = $this->makeDiscoveryViewer();
        $secondReporter = $this->makeDiscoveryViewer();

        Sanctum::actingAs($firstReporter);
        $this->postJson('/api/discovery/report', [
            'reported_user_id' => $target->id,
            'reason' => 'اسپم',
        ])->assertCreated();

        Sanctum::actingAs($secondReporter);
        $this->postJson('/api/discovery/report', [
            'reported_user_id' => $target->id,
            'reason' => 'اسپم',
        ])->assertCreated();

        $this->assertSame(2, UserReport::query()->where('reported_user_id', $target->id)->count());
    }

    public function test_self_report_is_rejected(): void
    {
        $reporter = $this->makeDiscoveryViewer();

        Sanctum::actingAs($reporter);

        $this->postJson('/api/discovery/report', [
            'reported_user_id' => $reporter->id,
            'reason' => 'اسپم',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::DiscoveryCannotReportSelf->value);

        $this->assertDatabaseCount('user_reports', 0);
    }
}
