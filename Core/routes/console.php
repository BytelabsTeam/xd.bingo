<?php

use App\Jobs\DispatchAiMatchDailyRemindersJob;
use App\Jobs\DispatchNeverChattedRebuildJob;
use App\Jobs\DispatchOnboardingIncompleteRemindersJob;
use App\Jobs\ExpireDirectRequestsJob;
use App\Services\Chat\ChatInboxService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('chat:inbox-backfill', function (ChatInboxService $inbox): void {
    $count = $inbox->backfillAll();
    $this->info("Backfilled inbox rows for {$count} sessions.");
})->purpose('Rebuild member_chat_inbox from existing chat sessions');

Schedule::job(new ExpireDirectRequestsJob)->everyFiveMinutes();
Schedule::job(new DispatchAiMatchDailyRemindersJob)->everyMinute();
Schedule::job(new DispatchOnboardingIncompleteRemindersJob)->everyMinute();
Schedule::job(new DispatchNeverChattedRebuildJob)->everyMinute();
Schedule::command('admin:warm-member-analytics')->everyFifteenMinutes();
Schedule::command('admin:warm-member-leaderboard')->everyFiveMinutes();
