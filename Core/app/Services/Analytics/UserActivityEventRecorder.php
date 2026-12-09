<?php

namespace App\Services\Analytics;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records at-most-one presence activity event per user per analytics hour (Asia/Tehran).
 */
class UserActivityEventRecorder
{
    public const TIMEZONE = 'Asia/Tehran';

    public function recordPresence(User $user): void
    {
        $hour = Carbon::now(self::TIMEZONE)->startOfHour()->utc();

        DB::table('user_activity_events')->insertOrIgnore([
            'user_id' => $user->id,
            'activity_hour' => $hour,
            'source' => 'presence',
            'created_at' => now(),
        ]);
    }
}
