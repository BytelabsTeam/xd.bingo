<?php

namespace App\Services\Support;

use App\Models\User;

class SupportAgentRegistry
{
    /**
     * Support participants: dedicated agents (`is_support && !is_admin`) plus all admins.
     *
     * @return list<int>
     */
    public function allSupportAgentIds(): array
    {
        return User::query()
            ->where(function ($query): void {
                $query->where('is_admin', true)
                    ->orWhere(function ($q): void {
                        $q->where('is_support', true)->where('is_admin', false);
                    });
            })
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function isSupportAgent(User $user): bool
    {
        return (bool) $user->is_admin || ((bool) $user->is_support && ! $user->is_admin);
    }

    public function isSupportAgentId(int $userId): bool
    {
        return User::query()
            ->whereKey($userId)
            ->where(function ($query): void {
                $query->where('is_admin', true)
                    ->orWhere(function ($q): void {
                        $q->where('is_support', true)->where('is_admin', false);
                    });
            })
            ->exists();
    }
}
