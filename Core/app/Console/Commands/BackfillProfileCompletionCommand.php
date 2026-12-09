<?php

namespace App\Console\Commands;

use App\Jobs\BackfillProfileCompletionJob;
use App\Models\User;
use App\Services\Cli\ProfileCompletionBackfillProgress;
use App\Services\Profile\ProfileCompletionService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class BackfillProfileCompletionCommand extends Command
{
    protected $signature = 'profile:backfill-completion';

    protected $description = 'Queue profile_completed sync for members who may already meet current enrichment requirements (no reward)';

    public function handle(
        ProfileCompletionBackfillProgress $progress,
        ProfileCompletionService $completion,
    ): int {
        $version = $completion->currentVersion();

        $targetIds = User::query()
            ->where('is_admin', false)
            ->whereNotNull('height')
            ->whereNotNull('bio')
            ->whereHas('moreInfo')
            ->whereHas('ownTags')
            ->whereHas('profilePhotos', static function ($query): void {
                $query->where('is_primary', true);
            })
            ->where(function ($query) use ($version): void {
                $query->where('profile_completed', false)
                    ->orWhereNull('profile_completion_version')
                    ->orWhere('profile_completion_version', '<', $version);
            })
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($targetIds === []) {
            $this->info("No users need profile completion backfill for version {$version}.");

            return self::SUCCESS;
        }

        $operationId = (string) Str::uuid();
        $progress->start($operationId, count($targetIds));

        $this->info('Queuing '.count($targetIds)." users on core_cli_profile_completion (operation {$operationId}, version {$version}).");

        foreach ($targetIds as $userId) {
            BackfillProfileCompletionJob::dispatch($operationId, $userId);
            $this->line("queued user {$userId}");
        }

        $this->info('Waiting for workers…');

        while (true) {
            foreach ($progress->drainEvents($operationId) as $event) {
                $userId = $event['user_id'];
                if ($event['ok']) {
                    $this->line("done user {$userId}");
                } else {
                    $this->line("failed user {$userId}");
                }
            }

            $snapshot = $progress->snapshot($operationId);
            if ($snapshot['remaining'] <= 0) {
                break;
            }

            usleep(200_000);
        }

        foreach ($progress->drainEvents($operationId) as $event) {
            $userId = $event['user_id'];
            if ($event['ok']) {
                $this->line("done user {$userId}");
            } else {
                $this->line("failed user {$userId}");
            }
        }

        $snapshot = $progress->snapshot($operationId);
        $failedIds = $snapshot['failed_ids'];

        $reportPath = base_path('failed_users.json');
        file_put_contents($reportPath, json_encode([
            'operation_id' => $operationId,
            'version' => $version,
            'failed_ids' => $failedIds,
            'failed' => $snapshot['failed'],
            'succeeded' => $snapshot['succeeded'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");

        $progress->forget($operationId);

        $this->info("finished: succeeded={$snapshot['succeeded']} failed={$snapshot['failed']}");
        $this->info("failed_users.json written to {$reportPath}");
        $this->info('کارش تموم شد');

        return self::SUCCESS;
    }
}
