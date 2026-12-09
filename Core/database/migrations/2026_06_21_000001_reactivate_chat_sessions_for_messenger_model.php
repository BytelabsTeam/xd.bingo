<?php

use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Models\ChatSession;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('chat_sessions')
            ->where('status', ChatSessionStatus::Ended->value)
            ->whereIn('product_line', [
                ChatProductLine::DirectChat->value,
                ChatProductLine::RandomMatch->value,
            ])
            ->update([
                'status' => ChatSessionStatus::Active->value,
                'ended_at' => null,
            ]);

        ChatSession::query()
            ->directRequests()
            ->where('request_status', ChatRequestStatus::Accepted->value)
            ->orderBy('id')
            ->chunkById(100, function ($requests): void {
                foreach ($requests as $request) {
                    if (! $request->initiator_id || ! $request->recipient_id) {
                        continue;
                    }

                    $memberOneId = min($request->initiator_id, $request->recipient_id);
                    $memberTwoId = max($request->initiator_id, $request->recipient_id);

                    $exists = ChatSession::query()
                        ->directChat()
                        ->where('member_one_id', $memberOneId)
                        ->where('member_two_id', $memberTwoId)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    ChatSession::query()->create([
                        'product_line' => ChatProductLine::DirectChat,
                        'status' => ChatSessionStatus::Active,
                        'member_one_id' => $memberOneId,
                        'member_two_id' => $memberTwoId,
                        'started_at' => $request->started_at ?? now(),
                        'last_message_at' => $request->last_message_at,
                    ]);
                }
            });

        DB::table('member_chat_inbox')
            ->whereNotNull('last_message_at')
            ->update(['is_active' => true]);
    }

    public function down(): void
    {
        // Irreversible data migration.
    }
};
