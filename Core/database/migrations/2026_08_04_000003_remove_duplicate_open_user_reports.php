<?php

use App\Enums\ReportStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Clears report pairs written before the WS RPC replay guard (contract 5.18.0):
 * a single tap could insert two identical Open rows within the same second.
 */
return new class extends Migration
{
    /** Rows further apart than this are treated as genuine separate reports. */
    private const BURST_SECONDS = 5;

    public function up(): void
    {
        $pairs = DB::table('user_reports')
            ->select('reporter_id', 'reported_user_id')
            ->where('status', ReportStatus::Open->value)
            ->groupBy('reporter_id', 'reported_user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($pairs as $pair) {
            $duplicateIds = $this->duplicateIdsFor($pair->reporter_id, $pair->reported_user_id);

            if ($duplicateIds !== []) {
                DB::table('user_reports')->whereIn('id', $duplicateIds)->delete();
            }
        }
    }

    public function down(): void
    {
        // Irreversible — the deleted rows were exact duplicates of a kept report.
    }

    /**
     * @return list<int>
     */
    private function duplicateIdsFor(int $reporterId, int $reportedUserId): array
    {
        $rows = DB::table('user_reports')
            ->where('status', ReportStatus::Open->value)
            ->where('reporter_id', $reporterId)
            ->where('reported_user_id', $reportedUserId)
            ->orderBy('id')
            ->get(['id', 'reason', 'created_at']);

        $kept = null;
        $duplicateIds = [];

        foreach ($rows as $row) {
            if ($kept !== null && $this->isDuplicateOf($row, $kept)) {
                $duplicateIds[] = (int) $row->id;

                continue;
            }

            $kept = $row;
        }

        return $duplicateIds;
    }

    private function isDuplicateOf(object $row, object $kept): bool
    {
        if ($row->reason !== $kept->reason) {
            return false;
        }

        if ($row->created_at === null || $kept->created_at === null) {
            return false;
        }

        return abs(strtotime((string) $row->created_at) - strtotime((string) $kept->created_at)) <= self::BURST_SECONDS;
    }
};
