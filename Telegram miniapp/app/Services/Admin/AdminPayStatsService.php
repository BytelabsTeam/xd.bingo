<?php

namespace App\Services\Admin;

use App\Contracts\Core\AdminStatsClientInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Builds the /pay bot report from Core admin APIs:
 * - GET /api/admin/economy/revenue-report?from&to
 * - GET /api/admin/analytics/overview
 *
 * Shapes match anon-chat-core AdminEconomyService / AdminAnalyticsService.
 */
class AdminPayStatsService
{
    public function __construct(
        private readonly AdminStatsClientInterface $admin,
    ) {}

    public function buildReportText(): string
    {
        $tz = 'Asia/Tehran';
        $now = Carbon::now($tz);

        // Core defaults missing from/to to the last 30 days — never omit for "all time".
        $todayFrom = $now->copy()->startOfDay()->utc()->format('Y-m-d\TH:i:s\Z');
        $monthFrom = $now->copy()->startOfMonth()->utc()->format('Y-m-d\TH:i:s\Z');
        $allFrom = Carbon::create(2020, 1, 1, 0, 0, 0, 'UTC')->format('Y-m-d\TH:i:s\Z');
        $to = $now->copy()->endOfDay()->utc()->format('Y-m-d\TH:i:s\Z');

        try {
            $today = $this->admin->revenueReport($todayFrom, $to);
            $month = $this->admin->revenueReport($monthFrom, $to);
            $all = $this->admin->revenueReport($allFrom, $to);
            $overview = $this->admin->analyticsOverview();
        } catch (\Throwable $e) {
            Log::warning('admin_pay_stats_failed', ['message' => $e->getMessage()]);

            return "❌ دریافت آمار از Core ناموفق بود.\n".$e->getMessage();
        }

        $lines = [
            '📊 آمار پرداخت و اقتصاد',
            '🕐 '.$now->format('Y-m-d H:i').' (تهران)',
            '',
            '📅 امروز',
            ...$this->formatRevenueBlock($today),
            '',
            '📅 این ماه',
            ...$this->formatRevenueBlock($month),
            '',
            '📅 از ابتدا',
            ...$this->formatRevenueBlock($all),
        ];

        $overviewLines = $this->formatOverview($overview);
        if ($overviewLines !== []) {
            $lines[] = '';
            $lines[] = '📈 خلاصه پلتفرم';
            array_push($lines, ...$overviewLines);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<string>
     */
    private function formatRevenueBlock(array $report): array
    {
        $payments = is_array($report['payments'] ?? null) ? $report['payments'] : [];

        $lines = [
            '• پرداخت موفق: '.$this->num((int) ($payments['count'] ?? 0)),
            '• جمع پرداخت (ریال): '.$this->num((int) ($payments['total_irr'] ?? 0)),
        ];

        $byType = is_array($report['by_type'] ?? null) ? $report['by_type'] : [];
        if ($byType === []) {
            return $lines;
        }

        $lines[] = '• درآمد بر اساس نوع:';
        foreach ($byType as $type => $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = $this->transactionTypeLabel((string) $type);
            $line = '  – '.$label.': '
                .$this->num((int) ($row['count'] ?? 0)).' تراکنش';
            if (isset($row['estimated_irr']) && is_numeric($row['estimated_irr'])) {
                $line .= ' (~'.$this->num((int) $row['estimated_irr']).' ریال)';
            } elseif (isset($row['total_irr']) && is_numeric($row['total_irr'])) {
                $line .= ' (~'.$this->num((int) $row['total_irr']).' ریال)';
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Core AdminAnalyticsOverview:
     * members.{total,verified_count,verified_percent,by_platform}
     * engagement.{active_sessions,messages_today}
     *
     * @param  array<string, mixed>  $overview
     * @return list<string>
     */
    private function formatOverview(array $overview): array
    {
        $lines = [];

        $members = is_array($overview['members'] ?? null) ? $overview['members'] : [];
        if ($members !== []) {
            if (isset($members['total']) && is_numeric($members['total'])) {
                $lines[] = '• کل اعضا: '.$this->num((int) $members['total']);
            }
            if (isset($members['verified_count']) && is_numeric($members['verified_count'])) {
                $lines[] = '• اعضای تأییدشده: '.$this->num((int) $members['verified_count']);
            }
            if (isset($members['verified_percent']) && is_numeric($members['verified_percent'])) {
                $lines[] = '• درصد تأییدشده: '.$members['verified_percent'].'٪';
            }
            if (isset($members['onboarding_completed']) && is_numeric($members['onboarding_completed'])) {
                $lines[] = '• آنبوردینگ کامل: '.$this->num((int) $members['onboarding_completed']);
            }
            if (isset($members['onboarding_incomplete']) && is_numeric($members['onboarding_incomplete'])) {
                $lines[] = '• آنبوردینگ‌نشده: '.$this->num((int) $members['onboarding_incomplete']);
            }

            $byPlatform = is_array($members['by_platform'] ?? null) ? $members['by_platform'] : [];
            foreach ($byPlatform as $platform => $count) {
                if (! is_numeric($count)) {
                    continue;
                }
                $lines[] = '• اعضا ('.$platform.'): '.$this->num((int) $count);
            }
        }

        $engagement = is_array($overview['engagement'] ?? null) ? $overview['engagement'] : [];
        if (isset($engagement['active_sessions']) && is_numeric($engagement['active_sessions'])) {
            $lines[] = '• نشست‌های فعال: '.$this->num((int) $engagement['active_sessions']);
        }
        if (isset($engagement['messages_today']) && is_numeric($engagement['messages_today'])) {
            $lines[] = '• پیام امروز: '.$this->num((int) $engagement['messages_today']);
        }

        return $lines;
    }

    private function transactionTypeLabel(string $type): string
    {
        return match ($type) {
            'Purchase' => 'خرید پلن',
            'Spend' => 'مصرف سهمیه',
            'SignupBonus' => 'بونوس ثبت‌نام',
            'VerificationBonus' => 'بونوس تأیید',
            'ProfileCompletionBonus' => 'بونوس تکمیل پروفایل',
            'ReferralReward' => 'پاداش دعوت',
            'ReferralBonus' => 'بونوس دعوت',
            'AdminGrant' => 'شارژ ادمین',
            'AdminDeduct' => 'کسر ادمین',
            'Refund' => 'بازگشت وجه',
            default => $type,
        };
    }

    private function num(int $value): string
    {
        return number_format($value, 0, '.', ',');
    }
}
