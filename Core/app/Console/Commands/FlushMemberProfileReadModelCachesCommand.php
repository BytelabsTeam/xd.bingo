<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Account\AccountMeResponseCache;
use App\Services\Miniapp\MiniappBootstrapResponseCache;
use App\Services\Profile\ProfileResponseCache;
use Illuminate\Console\Command;

class FlushMemberProfileReadModelCachesCommand extends Command
{
    protected $signature = 'profile:flush-read-model-caches';

    protected $description = 'Forget account:me, profile:own, and miniapp:bootstrap read-model caches for all users';

    public function handle(
        AccountMeResponseCache $accountMe,
        ProfileResponseCache $profileCache,
        MiniappBootstrapResponseCache $bootstrapCache,
    ): int {
        $count = 0;

        User::query()
            ->orderBy('id')
            ->select('id')
            ->chunkById(500, function ($users) use ($accountMe, $profileCache, $bootstrapCache, &$count): void {
                foreach ($users as $user) {
                    $userId = (int) $user->id;
                    $accountMe->forget($userId);
                    $profileCache->forgetOwn($userId);
                    $bootstrapCache->forget($userId);
                    $count++;
                }
            });

        $this->info("Flushed account:me, profile:own, miniapp:bootstrap for {$count} users.");
        $this->info('کارش تموم شد');

        return self::SUCCESS;
    }
}
