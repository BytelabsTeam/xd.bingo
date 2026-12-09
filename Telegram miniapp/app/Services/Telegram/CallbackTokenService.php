<?php

namespace App\Services\Telegram;

use App\Models\TelegramCallbackToken;
use Illuminate\Support\Str;

class CallbackTokenService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(string $externalUserId, string $action, array $payload = []): string
    {
        $token = $this->generateToken($action, $payload);

        TelegramCallbackToken::query()->create([
            'token' => $token,
            'external_user_id' => $externalUserId,
            'action' => $action,
            'payload' => $payload,
            'expires_at' => now()->addDay(),
        ]);

        return $token;
    }

    public function resolve(string $token, string $externalUserId): ?TelegramCallbackToken
    {
        return TelegramCallbackToken::query()
            ->where('token', $token)
            ->where('external_user_id', $externalUserId)
            ->where('expires_at', '>', now())
            ->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function generateToken(string $action, array $payload): string
    {
        $maxBytes = (int) config('telegram.callback_data_max_bytes', 64);
        $base = $action.':'.Str::random(8);

        if (isset($payload['id'])) {
            $base = $action.':'.$payload['id'];
        }

        while (strlen($base) > $maxBytes) {
            $base = substr($base, 0, $maxBytes);
        }

        return $base;
    }
}
