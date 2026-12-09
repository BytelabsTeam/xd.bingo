<?php

namespace App\Services\Admin;

use App\Exceptions\BusinessRuleException;
use App\Http\Resources\AdminAdminResource;
use App\Models\User;
use App\Support\ApiErrorCode;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class AdminAdminsService
{
    /** @return AnonymousResourceCollection<int, AdminAdminResource> */
    public function list(?string $search, int $perPage = 20): AnonymousResourceCollection
    {
        $query = User::query()->where('is_admin', true);

        if ($search !== null && $search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('display_name', 'like', "%{$search}%")
                    ->orWhere('referral_code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('id', $search);
            });
        }

        $paginator = $query
            ->with(['platforms'])
            ->orderByDesc('id')
            ->paginate($perPage);

        return AdminAdminResource::collection($paginator);
    }

    public function grant(int $userId): AdminAdminResource
    {
        $user = User::query()->with('platforms')->find($userId);

        if ($user === null) {
            throw new BusinessRuleException(
                'Member not found.',
                'admin.member_not_found',
            );
        }

        if ($user->is_admin) {
            throw new BusinessRuleException(
                'This member is already an admin.',
                ApiErrorCode::AuthAdminAlreadyAdmin,
            );
        }

        $user->is_admin = true;
        $user->save();

        return new AdminAdminResource($user->fresh(['platforms']));
    }

    /**
     * @return array{admin: AdminAdminResource|null, self_revoked: bool}
     */
    public function revoke(User $target, User $actor): array
    {
        if (! $target->is_admin) {
            return [
                'admin' => null,
                'self_revoked' => false,
            ];
        }

        $adminCount = User::query()->where('is_admin', true)->count();

        if ($adminCount <= 1) {
            throw new BusinessRuleException(
                'The last admin cannot be revoked.',
                ApiErrorCode::AuthCannotRevokeLastAdmin,
            );
        }

        DB::transaction(function () use ($target): void {
            $target->is_admin = false;
            $target->save();
            $target->tokens()->delete();
        });

        $selfRevoked = $actor->id === $target->id;

        return [
            'admin' => $selfRevoked ? null : new AdminAdminResource($target->fresh(['platforms'])),
            'self_revoked' => $selfRevoked,
        ];
    }
}
