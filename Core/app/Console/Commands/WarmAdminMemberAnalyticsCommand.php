<?php

namespace App\Console\Commands;

use App\Services\Admin\AdminMemberAnalyticsService;
use Illuminate\Console\Command;

class WarmAdminMemberAnalyticsCommand extends Command
{
    protected $signature = 'admin:warm-member-analytics';

    protected $description = 'Warm the admin member analytics cache snapshot';

    public function handle(AdminMemberAnalyticsService $analytics): int
    {
        $analytics->warm();
        $this->info('Admin member analytics cache warmed.');

        return self::SUCCESS;
    }
}
