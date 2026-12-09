<?php

namespace App\Services\MiniApp;

use App\Exceptions\InvalidInitDataException;
use Illuminate\Http\Request;

class TelegramInitDataValidator
{
    private const MAX_AUTH_AGE_SECONDS = 86400;

    /**
     * @return array{id: string, username?: string, first_name?: string, last_name?: string, language_code?: string, auth_date?: int, start_param?: string|null}
     */
    public function validate(string $initData): array
    {
        if ($initData === '') {
            throw new InvalidInitDataException('initData is empty.');
        }

        $botToken = (string) config('miniapp.bot_token');
        if ($botToken === '') {
            throw new InvalidInitDataException('Bot token is not configured.');
        }

        // استفاده از متد isSafe برای اعتبارسنجی امضا
        if (!$this->isSafe($botToken, $initData)) {
            throw new InvalidInitDataException('initData signature is invalid.');
        }

        // استخراج پارامترها برای دریافت user و auth_date
        parse_str($initData, $params);

        $authDate = isset($params['auth_date']) ? (int) $params['auth_date'] : 0;
        if ($authDate > 0 && (time() - $authDate) > self::MAX_AUTH_AGE_SECONDS) {
            throw new InvalidInitDataException('initData has expired.');
        }

        $userJson = $params['user'] ?? null;
        if (!is_string($userJson) || $userJson === '') {
            throw new InvalidInitDataException('initData user is missing.');
        }

        /** @var array<string, mixed>|null $user */
        $user = json_decode($userJson, true);
        if (!is_array($user) || !isset($user['id'])) {
            throw new InvalidInitDataException('initData user is invalid.');
        }

        $startParam = $params['start_param'] ?? null;

        return [
            'id' => (string) $user['id'],
            'username' => $user['username'] ?? null,
            'first_name' => $user['first_name'] ?? null,
            'last_name' => $user['last_name'] ?? null,
            'language_code' => $user['language_code'] ?? null,
            'auth_date' => $authDate > 0 ? $authDate : null,
            'start_param' => is_string($startParam) && $startParam !== '' ? $startParam : null,
        ];
    }

    /**
     * بررسی صحت امضای initData
     */
    public function isSafe(string $botToken, string $initData): bool
    {
        [$checksum, $sortedInitData] = $this->convertInitData($initData);
        $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $hash = bin2hex(hash_hmac('sha256', $sortedInitData, $secretKey, true));

        return 0 === strcmp($hash, $checksum);
    }

    /**
     * تبدیل رشته initData به هش و دیتای مرتب شده
     *
     * @return array{0: string, 1: string}
     */
    private function convertInitData(string $initData)
    {
        $initDataArray = explode('&', rawurldecode($initData));
        $needle = 'hash=';
        $hash = '';

        foreach ($initDataArray as &$data) {
            if (substr($data, 0, \strlen($needle)) === $needle) {
                $hash = substr_replace($data, '', 0, \strlen($needle));
                $data = null;
            }
        }
        $initDataArray = array_filter($initDataArray);
        sort($initDataArray);

        return [$hash, implode("\n", $initDataArray)];
    }

    /**
     * @return array{id: string, username?: string|null, first_name?: string|null, last_name?: string|null, language_code?: string|null, auth_date?: int|null, start_param?: string|null}
     */
    public function resolveFromRequest(Request $request): array
    {
        if (config('app.debug')) {
            $devUserId = $request->header('X-Dev-Telegram-User-Id');
            if (is_string($devUserId) && $devUserId !== '') {
                return [
                    'id' => $devUserId,
                    'first_name' => 'Dev',
                    'last_name' => 'User',
                ];
            }
        }

        $initData = $request->header('X-Telegram-Init-Data')
            ?? $request->header('X-Bale-Init-Data')
            ?? $request->input('init_data');

        if (!is_string($initData) || $initData === '') {
            throw new InvalidInitDataException('Telegram initData is missing.');
        }

        return $this->validate($initData);
    }
}