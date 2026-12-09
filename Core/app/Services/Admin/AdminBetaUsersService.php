<?php

namespace App\Services\Admin;

use App\Http\Resources\AdminBetaUserResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class AdminBetaUsersService
{
    /** @return AnonymousResourceCollection<int, AdminBetaUserResource> */
    public function list(?string $search, int $perPage = 20): AnonymousResourceCollection
    {
        $query = User::query()
            ->where('is_admin', false)
            ->where('is_beta', true);

        if ($search !== null && $search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('display_name', 'like', "%{$search}%")
                    ->orWhere('referral_code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('id', $search);
            });
        }

        $paginator = $query
            ->with(['platforms'])
            ->orderByDesc('id')
            ->paginate($perPage);

        return AdminBetaUserResource::collection($paginator);
    }

    /** @param  list<int>  $userIds */
    public function sync(array $userIds): void
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));

        DB::transaction(function () use ($userIds): void {
            User::query()
                ->where('is_beta', true)
                ->when($userIds !== [], fn ($q) => $q->whereNotIn('id', $userIds))
                ->update(['is_beta' => false]);

            if ($userIds !== []) {
                User::query()
                    ->where('is_admin', false)
                    ->whereIn('id', $userIds)
                    ->update(['is_beta' => true]);
            }
        });
    }

    /** @return list<int> */
    public function allBetaUserIds(): array
    {
        return User::query()
            ->where('is_beta', true)
            ->where('is_admin', false)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
