<?php

namespace App\Console\Commands;

use App\Services\Admin\AdminMemberLeaderboardService;
use Illuminate\Console\Command;

class WarmAdminMemberLeaderboardCommand extends Command
{
    protected $signature = 'admin:warm-member-leaderboard';

    protected $description = 'Warm the admin member engagement leaderboard cache for all ranges';

    public function handle(AdminMemberLeaderboardService $leaderboard): int
    {
        $leaderboard->warm();
        $this->info('Admin member leaderboard cache warmed.');

        return self::SUCCESS;
    }
}
