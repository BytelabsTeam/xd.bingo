<?php

namespace App\Services\Referral;

use App\Enums\MemberEventType;
use App\Enums\ProductSettingKey;
use App\Enums\ReferralAwardTrigger;
use App\Enums\ReferralStatus;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Settings\ProductSettingsService;
use Illuminate\Support\Facades\DB;

class ReferralQualificationService
{
    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly ReferralMilestoneService $milestones,
        private readonly IntegrationEventDispatcher $events,
        private readonly NahsenasMetrics $metrics,
    ) {}

    public function evaluateForUser(User $referee): void
    {
        if ($referee->referred_by_id === null || $referee->referral_status === null) {
            return;
        }

        if ($referee->referral_status !== ReferralStatus::Invited) {
            return;
        }

        if (! $this->isTriggerMet($referee, $this->resolvedTrigger())) {
            return;
        }

        DB::transaction(function () use ($referee): void {
            $referee->refresh();
            if ($referee->referral_status !== ReferralStatus::Invited) {
                return;
            }

            $referee->update([
                'referral_status' => ReferralStatus::Qualified,
                'referral_qualified_at' => now(),
            ]);

            if ($this->metrics->enabled()) {
                $this->metrics->incrementReferralQualified();
            }

            $referrer = User::query()->lockForUpdate()->find($referee->referred_by_id);
            if (! $referrer) {
                return;
            }

            $referee->update([
                'referral_status' => ReferralStatus::Rewarded,
                'referral_rewarded_at' => now(),
            ]);

            $this->milestones->evaluate($referrer);

            $this->events->dispatchToAllLinkedPlatforms(
                MemberEventType::ReferralQualified,
                $referrer,
                $this->milestones->progressPayload($referee->id, $referrer->fresh()),
            );
        });
    }

    public function isTriggerMet(User $referee, ReferralAwardTrigger $trigger): bool
    {
        return match ($trigger) {
            ReferralAwardTrigger::Signup => true,
            ReferralAwardTrigger::OnboardingStarted => AiOnboardingSession::query()
                ->where('user_id', $referee->id)
                ->exists(),
            ReferralAwardTrigger::OnboardingCompleted => (bool) $referee->onboarding_completed,
        };
    }

    private function resolvedTrigger(): ReferralAwardTrigger
    {
        $value = (string) $this->settings->get(
            ProductSettingKey::ReferralAwardTrigger,
            ReferralAwardTrigger::OnboardingCompleted->value,
        );

        return ReferralAwardTrigger::tryFrom($value)
            ?? ReferralAwardTrigger::OnboardingCompleted;
    }
}
