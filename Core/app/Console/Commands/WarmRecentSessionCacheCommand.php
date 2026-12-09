<?php

namespace App\Console\Commands;

use App\Models\MemberChatInbox;
use App\Services\ReadModels\RedisReadModelStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class WarmRecentSessionCacheCommand extends Command
{
    protected $signature = 'chat:warm-recent-session-cache';

    protected $description = 'Warm Redis recent_session keys from member_chat_inbox';

    public function handle(RedisReadModelStore $readModels): int
    {
        $rows = MemberChatInbox::query()
            ->select('user_id', DB::raw('MAX(last_message_at) as max_last_message_at'))
            ->whereNotNull('last_message_at')
            ->groupBy('user_id')
            ->get();

        $warmed = 0;

        foreach ($rows as $row) {
            $inboxRow = MemberChatInbox::query()
                ->where('user_id', $row->user_id)
                ->where('last_message_at', $row->max_last_message_at)
                ->orderByDesc('session_id')
                ->first();

            if ($inboxRow === null) {
                continue;
            }

            $readModels->setRecentSessionId((int) $row->user_id, (int) $inboxRow->session_id);
            $warmed++;
        }

        $this->info("Warmed {$warmed} recent session cache entries.");

        return self::SUCCESS;
    }
}
