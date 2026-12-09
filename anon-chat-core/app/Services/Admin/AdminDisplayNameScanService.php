<?php

namespace App\Services\Admin;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\Account\MemberReadModelCacheInvalidator;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Support\DisplayName;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AdminDisplayNameScanService
{
    public function __construct(
        private readonly MemberReadModelCacheInvalidator $memberCaches,
        private readonly MiniappBootstrapCacheInvalidator $bootstrapCaches,
    ) {}

    /**
     * @return array{items: list<array{id: int, display_name: string}>, total: int}
     */
    public function scan(): array
    {
        $items = [];

        User::query()
            ->where('is_admin', false)
            ->where('account_status', AccountStatus::Active)
            ->whereNotNull('display_name')
            ->where('display_name', '!=', '')
            ->orderBy('id')
            ->select(['id', 'display_name'])
            ->cursor()
            ->each(function (User $user) use (&$items): void {
                $name = (string) $user->display_name;
                if (DisplayName::isValidIgnoringSpaces($name)) {
                    return;
                }

                $items[] = [
                    'id' => (int) $user->id,
                    'display_name' => $name,
                ];
            });

        return [
            'items' => $items,
            'total' => count($items),
        ];
    }

    public function updateDisplayName(User $user, string $displayName): User
    {
        $this->assertEditableMember($user);

        $trimmed = trim($displayName);

        if (! DisplayName::isValid($trimmed)) {
            throw ValidationException::withMessages([
                'display_name' => [__('validation.display_name_charset')],
            ]);
        }

        $user->update(['display_name' => $trimmed]);
        $this->memberCaches->forgetForUser((int) $user->id);
        $this->bootstrapCaches->refreshProfileAndBootstrap($user->fresh());

        return $user->fresh();
    }

    private function assertEditableMember(User $user): void
    {
        if ($user->is_admin || $user->account_status !== AccountStatus::Active) {
            throw new NotFoundHttpException('Member not found.');
        }
    }
}
