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

        $params = $this->parseInitData($initData);
        $receivedHash = $params['hash'] ?? null;
        if (! is_string($receivedHash) || $receivedHash === '') {
            throw new InvalidInitDataException('initData signature is invalid.');
        }

        if (! $this->hashMatches($botToken, $params, $receivedHash)) {
            throw new InvalidInitDataException('initData signature is invalid.');
        }

        $authDate = isset($params['auth_date']) ? (int) $params['auth_date'] : 0;
        if ($authDate > 0 && (time() - $authDate) > self::MAX_AUTH_AGE_SECONDS) {
            throw new InvalidInitDataException('initData has expired.');
        }

        $userJson = $params['user'] ?? null;
        if (! is_string($userJson) || $userJson === '') {
            throw new InvalidInitDataException('initData user is missing.');
        }

        /** @var array<string, mixed>|null $user */
        $user = json_decode($userJson, true);
        if (! is_array($user) || ! isset($user['id'])) {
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
     * Bale Mini App docs: HMAC-SHA256 of data-check-string, key = HMAC-SHA256(bot_token, "WebAppData").
     * Same scheme as Telegram; laravel-bale MiniAppHelper uses parse_str + ksort, not rawurldecode-of-the-whole-string.
     *
     * @param  array<string, mixed>  $params
     */
    public function hashMatches(string $botToken, array $params, string $receivedHash): bool
    {
        unset($params['hash']);

        $pairs = [];
        foreach ($params as $key => $value) {
            if (! is_string($key) || $key === '' || ! is_scalar($value)) {
                continue;
            }
            $pairs[$key] = (string) $value;
        }

        ksort($pairs, SORT_STRING);

        $checkString = implode("\n", array_map(
            static fn (string $key, string $value): string => $key.'='.$value,
            array_keys($pairs),
            array_values($pairs),
        ));

        $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $expectedHash = hash_hmac('sha256', $checkString, $secretKey);

        return hash_equals($expectedHash, $receivedHash);
    }

    /**
     * @return array<string, mixed>
     */
    public function parseInitData(string $initData): array
    {
        $raw = trim($initData);
        if ($raw === '') {
            return [];
        }

        // Whole-string encodeURIComponent (no raw &/=) — common when stuffing initData into a header.
        if (! str_contains($raw, '&') && ! str_contains($raw, '=') && str_contains($raw, '%')) {
            $raw = rawurldecode($raw);
        }

        parse_str($raw, $params);

        return is_array($params) ? $params : [];
    }

    /**
     * @return array{id: string, username?: string|null, first_name?: string|null, last_name?: string|null, language_code?: string|null, auth_date?: int|null, start_param?: string|null}
     */
    public function resolveFromRequest(Request $request): array
    {
        if (config('app.debug')) {
            $devUserId = $request->header('X-Dev-Bale-User-Id')
                ?? $request->header('X-Dev-Telegram-User-Id');
            if (is_string($devUserId) && $devUserId !== '') {
                return [
                    'id' => $devUserId,
                    'first_name' => 'Dev',
                    'last_name' => 'User',
                ];
            }
        }

        // JSON body first: Apache/cPanel often truncates or Latin-1-mangles `&` / Unicode in headers.
        $initData = $request->input('init_data')
            ?? $request->header('X-Bale-Init-Data')
            ?? $request->header('X-Telegram-Init-Data');

        if (! is_string($initData) || $initData === '') {
            throw new InvalidInitDataException('Bale initData is missing.');
        }

        $user = $this->validate($initData);

        $startParam = $user['start_param']
            ?? $request->header('X-Miniapp-Start-Param')
            ?? $request->query('tgWebAppStartParam')
            ?? $request->query('startapp');

        if (is_string($startParam) && $startParam !== '') {
            $user['start_param'] = $startParam;
        }

        return $user;
    }
}
