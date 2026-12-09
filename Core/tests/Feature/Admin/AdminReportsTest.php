<?php

namespace Tests\Feature\Admin;

use App\Enums\ReportSource;
use App\Enums\ReportStatus;
use App\Models\User;
use App\Models\UserReport;

class AdminReportsTest extends AdminTestCase
{
    public function test_lists_reports_with_filters_and_search(): void
    {
        $reporter = User::factory()->create(['display_name' => 'AlphaReporter']);
        $reported = User::factory()->create(['display_name' => 'BetaReported']);
        $otherReporter = User::factory()->create(['display_name' => 'OtherPerson']);
        $otherReported = User::factory()->create();

        UserReport::query()->create([
            'reporter_id' => $otherReporter->id,
            'reported_user_id' => $otherReported->id,
            'source' => ReportSource::Chat->value,
            'reason' => 'chat abuse',
            'status' => ReportStatus::Dismissed,
        ]);

        // Created after the Chat report so "oldest" should surface Chat first.
        $matching = UserReport::query()->create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'source' => ReportSource::Discovery->value,
            'reason' => 'spam in discovery',
            'status' => ReportStatus::Open,
        ]);

        $this->actingAsAdmin();

        $this->getJson('/api/admin/reports?status=Open&source=Discovery&q=AlphaReporter')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matching->id)
            ->assertJsonPath('data.0.reporter.display_name', 'AlphaReporter')
            ->assertJsonPath('data.0.reported_user.display_name', 'BetaReported');

        $this->getJson('/api/admin/reports?sort=oldest')
            ->assertOk()
            ->assertJsonPath('data.0.source', ReportSource::Chat->value);
    }

    public function test_updates_report_status(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $report = UserReport::query()->create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'source' => ReportSource::Discovery->value,
            'reason' => 'harassment',
            'status' => ReportStatus::Open,
        ]);

        $this->actingAsAdmin();

        $this->postJson("/api/admin/reports/{$report->id}/status", [
            'status' => ReportStatus::Reviewed->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', ReportStatus::Reviewed->value)
            ->assertJsonPath('data.id', $report->id);

        $this->assertDatabaseHas('user_reports', [
            'id' => $report->id,
            'status' => ReportStatus::Reviewed->value,
        ]);

        $this->postJson("/api/admin/reports/{$report->id}/status", [
            'status' => ReportStatus::Dismissed->value,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', ReportStatus::Dismissed->value);
    }

    public function test_update_report_rejects_invalid_status(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $report = UserReport::query()->create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'source' => ReportSource::Discovery->value,
            'reason' => null,
            'status' => ReportStatus::Open,
        ]);

        $this->actingAsAdmin();

        $this->postJson("/api/admin/reports/{$report->id}/status", [
            'status' => 'Nope',
        ])->assertUnprocessable();
    }
}
