<?php

namespace App\Services\MiniApp\Referral;

use App\Enums\ReferralStatus;
use App\Support\ReferralShareUrlNormalizer;

class ReferralResponseMapper
{
    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    public function mapCode(array $response): array
    {
        $code = (string) ($response['referral_code'] ?? '');

        $shareUrls = $response['share_urls'] ?? [];
        if (! is_array($shareUrls)) {
            $shareUrls = [];
        }

        $shareUrl = isset($response['share_url']) && is_string($response['share_url'])
            ? $response['share_url']
            : null;

        $normalizedUrls = ReferralShareUrlNormalizer::normalizeMap($shareUrls, $code);

        // Prefer Telegram template; never keep Core Web /invite/ as the active share_url.
        $telegramUrl = trim((string) ($normalizedUrls['Telegram'] ?? ''));
        $normalizedShareUrl = $telegramUrl !== ''
            ? $telegramUrl
            : ReferralShareUrlNormalizer::normalize($shareUrl, $code);

        if ($normalizedShareUrl === null || $normalizedShareUrl === '') {
            $normalizedShareUrl = ReferralShareUrlNormalizer::buildDefault($code);
        }

        if (($normalizedUrls['Telegram'] ?? '') === '' && $normalizedShareUrl) {
            $normalizedUrls['Telegram'] = $normalizedShareUrl;
        }

        $status = $response['referral_status'] ?? null;
        $statusValue = is_string($status) ? $status : null;

        return [
            'referral_code' => $code,
            'share_url' => $normalizedShareUrl,
            'share_urls' => $normalizedUrls,
            'referral_status' => $statusValue,
            'referral_status_label' => $this->statusLabel($statusValue),
        ];
    }

    /**
     * @param  array<int|string, mixed>  $response
     * @return array<int, array<string, mixed>>
     */
    public function mapInvites(array $response): array
    {
        $items = $this->extractList($response);

        return array_values(array_map(fn (array $item): array => $this->mapInvite($item), $items));
    }

    /**
     * Contract 10.0.0 — milestone plan rewards summary.
     *
     * @param  array<string, mixed>  $response
     * @return array{
     *     qualified_count: int,
     *     program_started_at: string|null,
     *     milestones: list<array<string, mixed>>,
     *     next_milestone: array<string, mixed>|null
     * }
     */
    public function mapRewardsSummary(array $response): array
    {
        $milestonesRaw = $response['milestones'] ?? [];
        if (! is_array($milestonesRaw)) {
            $milestonesRaw = [];
        }

        $milestones = [];
        foreach ($milestonesRaw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $milestones[] = $this->mapMilestoneItem($item);
        }

        $programStartedAt = $response['program_started_at'] ?? null;

        return [
            'qualified_count' => max(0, (int) ($response['qualified_count'] ?? 0)),
            'program_started_at' => is_string($programStartedAt) ? $programStartedAt : null,
            'milestones' => $milestones,
            'next_milestone' => $this->mapNextMilestone($response['next_milestone'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{
     *     milestone_key: string,
     *     threshold: int,
     *     plan_code: string,
     *     duration: string,
     *     claimed: bool,
     *     granted: bool,
     *     claimed_at: string|null
     * }
     */
    private function mapMilestoneItem(array $item): array
    {
        $key = $this->normalizeMilestoneKey($item['milestone_key'] ?? $item['plan_code'] ?? 'pro');
        $claimedAt = $item['claimed_at'] ?? null;

        return [
            'milestone_key' => $key,
            'threshold' => max(0, (int) ($item['threshold'] ?? 0)),
            'plan_code' => $this->normalizeMilestoneKey($item['plan_code'] ?? $key),
            'duration' => is_string($item['duration'] ?? null) ? (string) $item['duration'] : '1_month',
            'claimed' => (bool) ($item['claimed'] ?? false),
            'granted' => (bool) ($item['granted'] ?? false),
            'claimed_at' => is_string($claimedAt) ? $claimedAt : null,
        ];
    }

    /**
     * @return array{
     *     milestone_key: string,
     *     plan_code: string,
     *     threshold: int,
     *     remaining: int
     * }|null
     */
    private function mapNextMilestone(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $key = $this->normalizeMilestoneKey($raw['milestone_key'] ?? $raw['plan_code'] ?? 'pro');

        return [
            'milestone_key' => $key,
            'plan_code' => $this->normalizeMilestoneKey($raw['plan_code'] ?? $key),
            'threshold' => max(0, (int) ($raw['threshold'] ?? 0)),
            'remaining' => max(0, (int) ($raw['remaining'] ?? 0)),
        ];
    }

    private function normalizeMilestoneKey(mixed $raw): string
    {
        $key = is_string($raw) ? strtolower($raw) : '';

        return in_array($key, ['pro', 'plus', 'ultra'], true) ? $key : 'pro';
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function mapInvite(array $item): array
    {
        $status = $item['status'] ?? null;
        $statusValue = is_string($status) ? $status : null;

        return [
            'user_id' => (int) ($item['user_id'] ?? 0),
            'display_name' => isset($item['display_name']) && is_string($item['display_name'])
                ? $item['display_name']
                : null,
            'status' => $statusValue,
            'status_label' => $this->statusLabel($statusValue),
            'invited_at' => $item['invited_at'] ?? null,
            'qualified_at' => $item['qualified_at'] ?? null,
            'rewarded_at' => $item['rewarded_at'] ?? null,
        ];
    }

    private function statusLabel(?string $status): ?string
    {
        if ($status === null || $status === '') {
            return null;
        }

        return match (ReferralStatus::tryFrom($status)) {
            ReferralStatus::Invited => 'دعوت‌شده',
            ReferralStatus::Qualified => 'واجد شرایط',
            ReferralStatus::Rewarded => 'پاداش‌دهی‌شده',
            default => $status,
        };
    }

    /**
     * @param  array<int|string, mixed>  $response
     * @return array<int, array<string, mixed>>
     */
    private function extractList(array $response): array
    {
        if ($response === []) {
            return [];
        }

        if (array_is_list($response)) {
            /** @var array<int, array<string, mixed>> */
            return array_values(array_filter($response, 'is_array'));
        }

        foreach (['data', 'items'] as $key) {
            if (isset($response[$key]) && is_array($response[$key]) && array_is_list($response[$key])) {
                /** @var array<int, array<string, mixed>> */
                return array_values(array_filter($response[$key], 'is_array'));
            }
        }

        return [];
    }
}
