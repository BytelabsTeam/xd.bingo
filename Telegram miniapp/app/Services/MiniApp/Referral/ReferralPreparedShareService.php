<?php

namespace App\Services\MiniApp\Referral;

use App\Contracts\Telegram\TelegramApiClientInterface;
use App\Support\ReferralShareUrlNormalizer;
use RuntimeException;

/**
 * Prepares a Telegram {@see savePreparedInlineMessage} payload so the Mini App
 * can call WebApp.shareMessage(msg_id) for referral invites.
 *
 * Like the ads Livewire flow: the client already has the share URL (via WS RPC);
 * this service only talks to the Telegram Bot API — never Core member HTTP.
 *
 * @see https://core.telegram.org/bots/api#savepreparedinlinemessage
 * @see https://core.telegram.org/bots/webapps#initializing-mini-apps (shareMessage)
 */
class ReferralPreparedShareService
{
    public function __construct(
        private readonly TelegramApiClientInterface $telegramApi,
    ) {}

    /**
     * @return array{id: string, expiration_date: int|null, share_url: string}
     */
    public function prepare(string $externalUserId, string $shareUrl, string $referralCode = ''): array
    {
        $telegramUserId = (int) $externalUserId;
        if ($telegramUserId <= 0 || (string) $telegramUserId !== trim($externalUserId)) {
            throw new RuntimeException('شناسه کاربر تلگرام نامعتبر است.');
        }

        if (! trim((string) config('telegram.bot_token'))) {
            throw new RuntimeException('توکن بات تلگرام پیکربندی نشده است.');
        }

        $code = strtoupper(trim($referralCode));
        $shareUrl = trim($shareUrl);

        if ($code !== '') {
            $normalized = ReferralShareUrlNormalizer::normalize($shareUrl !== '' ? $shareUrl : null, $code);
            $shareUrl = trim((string) ($normalized ?? ''));
        }

        if ($shareUrl === '' && $code !== '') {
            $shareUrl = (string) (ReferralShareUrlNormalizer::buildDefault($code) ?? '');
        }

        if ($shareUrl === '' || ! preg_match('#^https?://#i', $shareUrl)) {
            throw new RuntimeException('لینک دعوت در دسترس نیست.');
        }

        $messageText = implode("\n", [
            'سلام دوست خوبم 💛',
            'یه جای قشنگ پیدا کردم به اسم XD که می‌تونی توش با آدم‌های جدید آشنا بشی و ناشناس حرف بزنی.',
            'اگه دوست داشتی بیا پیشمون؛ خیلی خوشحال می‌شم تو هم باشی.',
            '',
            $shareUrl,
        ]);

        // Unique per prepare call — Telegram rejects reuse of a consumed prepared message.
        $resultId = 'ref_'.substr(hash('sha256', $externalUserId.'|'.$shareUrl.'|'.microtime(true)), 0, 16);

        $result = [
            'type' => 'article',
            'id' => $resultId,
            'title' => 'دعوت به XD',
            'description' => 'بیا با آدم‌های جدید آشنا شو',
            'input_message_content' => [
                'message_text' => $messageText,
                'disable_web_page_preview' => false,
            ],
            'reply_markup' => [
                'inline_keyboard' => [
                    [
                        [
                            'text' => 'ورود به XD',
                            'url' => $shareUrl,
                        ],
                    ],
                ],
            ],
        ];

        try {
            $prepared = $this->telegramApi->request('savePreparedInlineMessage', [
                'user_id' => $telegramUserId,
                'result' => $result,
                'allow_user_chats' => true,
                'allow_bot_chats' => false,
                'allow_group_chats' => true,
                'allow_channel_chats' => true,
            ]);
        } catch (RuntimeException $e) {
            $description = $e->getMessage();
            if (str_contains(strtolower($description), 'token')) {
                throw new RuntimeException('توکن بات تلگرام نامعتبر است.', 0, $e);
            }

            throw new RuntimeException(
                'آماده‌سازی پیام دعوت در تلگرام ناموفق بود: '.$description,
                0,
                $e,
            );
        }

        $id = trim((string) ($prepared['id'] ?? ''));
        if ($id === '') {
            throw new RuntimeException('آماده‌سازی پیام دعوت ناموفق بود.');
        }

        $expiration = isset($prepared['expiration_date'])
            ? (int) $prepared['expiration_date']
            : null;

        return [
            'id' => $id,
            'expiration_date' => $expiration,
            'share_url' => $shareUrl,
        ];
    }
}
