<?php

namespace App\Services\Admin;

use App\Enums\AccountStatus;
use App\Enums\Platform;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AdminBroadcastAudienceQuery
{
    /**
     * @param  array<string, mixed>  $segment
     * @return Builder<User>
     */
    public function query(array $segment): Builder
    {
        $query = User::query()
            ->whereNotNull('active_platform')
            ->where('active_platform', '!=', Platform::Web->value)
            ->whereExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('user_platforms')
                    ->whereColumn('user_platforms.user_id', 'users.id')
                    ->whereColumn('user_platforms.platform', 'users.active_platform');
            });

        $excludeBanned = (bool) ($segment['exclude_banned'] ?? true);
        $excludeDeleted = (bool) ($segment['exclude_deleted'] ?? true);
        $excludeSuspended = (bool) ($segment['exclude_suspended'] ?? true);

        $excluded = [];
        if ($excludeBanned) {
            $excluded[] = AccountStatus::Banned->value;
        }
        if ($excludeDeleted) {
            $excluded[] = AccountStatus::Deleted->value;
        }
        if ($excludeSuspended) {
            $excluded[] = AccountStatus::Suspended->value;
        }
        if ($excluded !== []) {
            $query->whereNotIn('account_status', $excluded);
        }

        if (array_key_exists('onboarding_completed', $segment) && $segment['onboarding_completed'] !== null) {
            $query->where('onboarding_completed', (bool) $segment['onboarding_completed']);
        }

        $inactiveForDays = $segment['inactive_for_days'] ?? null;
        $activeWithinDays = $segment['active_within_days'] ?? null;

        if (is_numeric($inactiveForDays) && (int) $inactiveForDays > 0) {
            $cutoff = now()->subDays((int) $inactiveForDays);
            $query->where(function (Builder $q) use ($cutoff): void {
                $q->whereNull('last_active_at')
                    ->orWhere('last_active_at', '<=', $cutoff);
            });
        } elseif (is_numeric($activeWithinDays) && (int) $activeWithinDays > 0) {
            $cutoff = now()->subDays((int) $activeWithinDays);
            $query->whereNotNull('last_active_at')
                ->where('last_active_at', '>=', $cutoff);
        }

        return $query->orderBy('id');
    }

    /**
     * @param  array<string, mixed>  $segment
     */
    public function count(array $segment): int
    {
        return $this->query($segment)->count();
    }
}
