<?php

namespace App\Support;

use App\Enums\AccountStatus;
use App\Models\User;

final class DeletedAccountLabel
{
    public static function displayName(): string
    {
        return (string) config('nahsenas.deleted_account_display_name', 'Deleted account');
    }

    public static function isDeleted(?User $user): bool
    {
        return $user !== null && $user->account_status === AccountStatus::Deleted;
    }
}
