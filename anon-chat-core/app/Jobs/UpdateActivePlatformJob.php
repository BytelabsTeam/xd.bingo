<?php

namespace App\Jobs;

use App\Enums\Platform;
use App\Models\User;
use App\Services\Account\MemberReadModelCacheInvalidator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class UpdateActivePlatformJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $userId,
        public readonly Platform $platform,
    ) {}

    public function handle(): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null || $user->active_platform === $this->platform) {
            return;
        }

        $user->update([
            'active_platform' => $this->platform,
            'active_platform_at' => now(),
        ]);

        app(MemberReadModelCacheInvalidator::class)->forgetForUser($this->userId);
    }
}
