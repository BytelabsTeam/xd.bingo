<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramWebhookRegistrar;
use Illuminate\Console\Command;

class SetTelegramWebhookCommand extends Command
{
    protected $signature = 'telegram:set-webhook';

    protected $description = 'Register Telegram bot webhook URL with secret token';

    public function handle(TelegramWebhookRegistrar $registrar): int
    {
        $url = rtrim((string) config('app.url'), '/').config('telegram.webhook_path', '/telegram/webhook');
        $secret = config('telegram.webhook_secret');

        $registrar->setWebhook($url, is_string($secret) && $secret !== '' ? $secret : null);

        $this->info("Webhook set to {$url}");

        return self::SUCCESS;
    }
}
