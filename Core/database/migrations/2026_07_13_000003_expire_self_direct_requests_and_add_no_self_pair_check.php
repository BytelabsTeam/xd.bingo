<?php

use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONSTRAINT = 'chat_sessions_initiator_ne_recipient';

    public function up(): void
    {
        DB::table('chat_sessions')
            ->where('product_line', ChatProductLine::DirectRequest->value)
            ->whereNotNull('initiator_id')
            ->whereColumn('initiator_id', 'recipient_id')
            ->update([
                'request_status' => ChatRequestStatus::Expired->value,
                'updated_at' => now(),
            ]);

        // MariaDB rejects CHECK on FK columns (error 1901 / MDEV-30606).
        // Self-pairs are still expired above and blocked in DirectRequestService.
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            DB::statement(
                'ALTER TABLE chat_sessions ADD CONSTRAINT '.self::CONSTRAINT
                .' CHECK (initiator_id IS NULL OR recipient_id IS NULL OR initiator_id <> recipient_id)'
            );
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE chat_sessions DROP CONSTRAINT IF EXISTS '.self::CONSTRAINT);
        }
    }
};
