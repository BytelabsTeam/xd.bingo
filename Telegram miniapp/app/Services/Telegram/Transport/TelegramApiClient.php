<?php

namespace App\Services\Telegram\Transport;

use App\Contracts\Telegram\TelegramApiClientInterface;
use App\Exceptions\TelegramRateLimitException;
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
            throw new \RuntimeException('TELEGRAM_BOT_TOKEN is not configured.');
        }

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
            throw new \RuntimeException('TELEGRAM_BOT_TOKEN is not configured.');
        }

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

        $description = (string) ($body['description'] ?? 'Telegram API error');

        throw new \RuntimeException($description);
    }
}
