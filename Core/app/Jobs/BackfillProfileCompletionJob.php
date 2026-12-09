<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Account\MemberReadModelCacheInvalidator;
use App\Services\Cli\ProfileCompletionBackfillProgress;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Services\Profile\ProfileCompletionService;
use App\Services\Profile\ProfileResponseCache;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class BackfillProfileCompletionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public string $operationId,
        public int $userId,
    ) {
        $this->onQueue('core_cli_profile_completion');
    }

    public function handle(ProfileCompletionService $completion): void
    {
        $succeeded = false;

        try {
            $user = User::query()->with('ownTags')->find($this->userId);
            if ($user === null || $user->is_admin) {
                return;
            }

            $completion->sync($user);
            $fresh = $user->fresh() ?? $user;
            app(MemberReadModelCacheInvalidator::class)->forgetForUser((int) $fresh->id);
            app(ProfileResponseCache::class)->forgetOwn((int) $fresh->id);
            app(MiniappBootstrapCacheInvalidator::class)->refreshBootstrap($fresh);
            $succeeded = true;
        } catch (Throwable $e) {
            Log::error('cli.profile_completion_backfill.failed', [
                'operation_id' => $this->operationId,
                'user_id' => $this->userId,
                'error' => $e->getMessage(),
            ]);
        } finally {
            $this->finishOnce($succeeded);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->finishOnce(false);
    }

    private function finishOnce(bool $succeeded): void
    {
        $key = "cli_profile_completion_backfill_job_done:{$this->operationId}:{$this->userId}";
        if (! Cache::add($key, $succeeded ? 'ok' : 'fail', 86400)) {
            return;
        }

        app(ProfileCompletionBackfillProgress::class)->markFinished(
            $this->operationId,
            $this->userId,
            $succeeded,
        );
    }
}
