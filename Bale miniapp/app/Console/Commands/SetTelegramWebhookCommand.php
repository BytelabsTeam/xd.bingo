<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramWebhookRegistrar;
use Illuminate\Console\Command;

class SetTelegramWebhookCommand extends Command
{
    protected $signature = 'bale:set-webhook {--url= : Override webhook URL}';

    protected $description = 'Register Bale bot webhook URL (run from a machine that can reach tapi.bale.ai)';

    public function handle(TelegramWebhookRegistrar $registrar): int
    {
        $override = $this->option('url');
        $url = is_string($override) && $override !== ''
            ? $override
            : rtrim((string) config('app.url'), '/').config('telegram.webhook_path', '/bale/webhook');

        $registrar->setWebhook($url);

        $this->info("Webhook set to {$url}");

        return self::SUCCESS;
    }
}
