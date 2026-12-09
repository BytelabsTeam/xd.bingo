<?php

namespace Tests\Unit;

use App\Contracts\Core\AdminStatsClientInterface;
use App\Services\Admin\AdminPayStatsService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminPayStatsServiceTest extends TestCase
{
    #[Test]
    public function it_formats_revenue_and_overview_into_persian_report(): void
    {
        $admin = $this->createMock(AdminStatsClientInterface::class);
        $admin->method('revenueReport')->willReturnCallback(function (?string $from = null, ?string $to = null): array {
            // All-time window starts in 2020.
            if (is_string($from) && str_starts_with($from, '2020-')) {
                return [
                    'payments' => ['count' => 10, 'total_irr' => 500000],
                    'by_type' => [
                        'Purchase' => ['count' => 10, 'estimated_irr' => 500000],
                        'Spend' => ['count' => 40, 'estimated_irr' => -200000],
                    ],
                ];
            }

            return [
                'payments' => ['count' => 2, 'total_irr' => 40000],
                'by_type' => [],
            ];
        });
        $admin->method('analyticsOverview')->willReturn([
            'members' => [
                'total' => 1200,
                'verified_count' => 300,
                'verified_percent' => 25.0,
                'onboarding_completed' => 900,
                'onboarding_incomplete' => 300,
                'by_platform' => [
                    'Telegram' => 800,
                    'Bale' => 300,
                    'Web' => 100,
                ],
            ],
            'engagement' => [
                'active_sessions' => 15,
                'messages_today' => 42,
            ],
            'economy' => [
                'last_30_days' => [
                    'Purchase' => ['total_coins' => 500, 'count' => 10],
                    'Spend' => ['total_coins' => -200, 'count' => 40],
                ],
            ],
        ]);

        $text = (new AdminPayStatsService($admin))->buildReportText();

        $this->assertStringContainsString('آمار پرداخت', $text);
        $this->assertStringContainsString('امروز', $text);
        $this->assertStringContainsString('این ماه', $text);
        $this->assertStringContainsString('از ابتدا', $text);
        $this->assertStringContainsString('500,000', $text);
        $this->assertStringNotContainsString('سکه', $text);
        $this->assertStringContainsString('کل اعضا: 1,200', $text);
        $this->assertStringContainsString('اعضای تأییدشده: 300', $text);
        $this->assertStringContainsString('آنبوردینگ کامل: 900', $text);
        $this->assertStringContainsString('آنبوردینگ‌نشده: 300', $text);
        $this->assertStringContainsString('اعضا (Telegram): 800', $text);
        $this->assertStringContainsString('نشست‌های فعال: 15', $text);
        $this->assertStringContainsString('پیام امروز: 42', $text);
        $this->assertStringContainsString('خرید پلن', $text);
    }
}
