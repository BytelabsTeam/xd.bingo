<?php

namespace App\Console\Commands;

use App\Services\Chat\NeverChattedMembersStore;
use Illuminate\Console\Command;

class RebuildNeverChattedMembersCommand extends Command
{
    protected $signature = 'chat:rebuild-never-chatted
                            {--scheduled : Only rebuild at 05:00 Asia/Tehran with a daily coordinator lock}';

    protected $description = 'Rebuild the Redis SET of onboarded members with no chat_sessions (has_chat badge source)';

    public function handle(NeverChattedMembersStore $store): int
    {
        if ($this->option('scheduled')) {
            $count = $store->runScheduledRebuild();
            if ($count === null) {
                $this->info('Skipped (not 05:00 Tehran or lock held).');

                return self::SUCCESS;
            }

            $this->info("Rebuilt never-chatted SET with {$count} member(s).");

            return self::SUCCESS;
        }

        $count = $store->rebuild();
        $this->info("Rebuilt never-chatted SET with {$count} member(s).");

        return self::SUCCESS;
    }
}
