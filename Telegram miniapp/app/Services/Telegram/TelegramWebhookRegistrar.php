<?php

namespace App\Services\Telegram;

use App\Contracts\Telegram\TelegramApiClientInterface;

class TelegramWebhookRegistrar
{
    public function __construct(
        private readonly TelegramApiClientInterface $api,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function setWebhook(string $url, ?string $secretToken = null): array
    {
        $payload = [
            'url' => $url,
            'allowed_updates' => config('telegram.allowed_updates', ['message', 'callback_query']),
            'max_webhook_connections' => (int) config('telegram.max_webhook_connections', 40),
        ];

        if ($secretToken) {
            $payload['secret_token'] = $secretToken;
        }

        return $this->api->request('setWebhook', $payload);
    }

    /** @return array<string, mixed> */
    public function getWebhookInfo(): array
    {
        return $this->api->request('getWebhookInfo');
    }

    /** @return array<string, mixed> */
    public function deleteWebhook(): array
    {
        return $this->api->request('deleteWebhook');
    }
}
