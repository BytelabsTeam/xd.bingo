<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Profile\ProfileCompletionService;
use Illuminate\Console\Command;

class InvalidateProfileCompletionCommand extends Command
{
    protected $signature = 'profile:invalidate-completion';

    protected $description = 'Set profile_completed=false for members whose profile_completion_version is below the current config version (no ledger changes)';

    public function handle(ProfileCompletionService $completion): int
    {
        $version = $completion->currentVersion();

        $updated = User::query()
            ->where('is_admin', false)
            ->where(function ($query) use ($version): void {
                $query->whereNull('profile_completion_version')
                    ->orWhere('profile_completion_version', '<', $version);
            })
            ->where('profile_completed', true)
            ->update(['profile_completed' => false]);

        $this->info("Invalidated profile_completed for {$updated} users (current version {$version}).");
        $this->info('کارش تموم شد');

        return self::SUCCESS;
    }
}
