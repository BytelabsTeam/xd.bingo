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
        // Bale setWebhook accepts only `url` (no secret_token / allowed_updates).
        unset($secretToken);

        return $this->api->request('setWebhook', [
            'url' => $url,
        ]);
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
