<?php

namespace App\Services\Telegram\Transport;

use App\Contracts\Telegram\TelegramApiClientInterface;
use App\Exceptions\TelegramRateLimitException;
use App\Support\BaleMarkdownConverter;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class TelegramApiClient implements TelegramApiClientInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function request(string $method, array $params = []): array
    {
        $token = config('telegram.bot_token');

        if (! $token) {
            throw new \RuntimeException('BALE_BOT_TOKEN is not configured.');
        }

        $params = $this->adaptForBale($method, $params);

        $baseUrl = rtrim((string) config('telegram.api_base_url'), '/');
        $response = Http::timeout(15)
            ->acceptJson()
            ->asJson()
            ->post("{$baseUrl}/bot{$token}/{$method}", $params);

        return $this->decode($response);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, array{contents: string, filename: string}>  $files
     * @return array<string, mixed>
     */
    public function requestMultipart(string $method, array $params = [], array $files = []): array
    {
        $token = config('telegram.bot_token');

        if (! $token) {
            throw new \RuntimeException('BALE_BOT_TOKEN is not configured.');
        }

        $params = $this->adaptForBale($method, $params);

        $baseUrl = rtrim((string) config('telegram.api_base_url'), '/');
        $request = Http::timeout(30)->acceptJson();

        foreach ($files as $field => $file) {
            $request = $request->attach(
                (string) $field,
                (string) ($file['contents'] ?? ''),
                (string) ($file['filename'] ?? 'file.bin'),
            );
        }

        $fields = [];
        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }
            $fields[$key] = is_array($value)
                ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                : $value;
        }

        $response = $request->post("{$baseUrl}/bot{$token}/{$method}", $fields);

        return $this->decode($response);
    }

    /** @return array<string, mixed> */
    protected function decode(Response $response): array
    {
        $body = $response->json();

        if (! is_array($body)) {
            throw new \RuntimeException('Invalid Telegram API response.');
        }

        if (($body['ok'] ?? false) === true) {
            return is_array($body['result'] ?? null) ? $body['result'] : [];
        }

        if (($body['error_code'] ?? null) === 429) {
            $retryAfter = (int) ($body['parameters']['retry_after'] ?? 1);

            throw new TelegramRateLimitException($retryAfter);
        }

        $description = (string) ($body['description'] ?? 'Bale API error');

        throw new \RuntimeException($description);
    }

    /**
     * Bale Bot API is Telegram-shaped with a smaller method surface.
     * setWebhook accepts only `url`; HTML parse_mode is converted to Bale Markdown.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function adaptForBale(string $method, array $params): array
    {
        if (strcasecmp($method, 'setWebhook') === 0) {
            return [
                'url' => (string) ($params['url'] ?? ''),
            ];
        }

        if (($params['parse_mode'] ?? null) === 'HTML') {
            foreach (['text', 'caption'] as $field) {
                if (isset($params[$field]) && is_string($params[$field])) {
                    $params[$field] = BaleMarkdownConverter::fromHtml($params[$field]);
                }
            }
            unset($params['parse_mode']);
        }

        return $params;
    }
}
