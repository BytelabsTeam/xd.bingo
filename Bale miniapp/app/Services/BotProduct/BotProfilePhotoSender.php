<?php

namespace App\Services\BotProduct;

use App\Contracts\Telegram\TelegramApiClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Services\Core\Transport\CoreProxy;
use App\Support\NahsenasCoreUrl;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Telegram cannot fetch Core-internal / private asset URLs.
 * Download on the bot host (which can reach Core), then multipart-upload.
 */
class BotProfilePhotoSender
{
    private const MAX_BYTES = 9_000_000;

    public function __construct(
        private readonly TelegramApiClientInterface $telegramApi,
        private readonly TelegramMessengerInterface $telegram,
    ) {}

    /**
     * @param  array<string, mixed>  $user
     * @param  array<string, mixed>  $params  caption/parse_mode/reply_markup…
     * @return int|null  Telegram message_id when a photo was delivered
     */
    public function send(int|string $chatId, array $user, array $params = []): ?int
    {
        $candidates = $this->candidateUrls($user);

        foreach ($candidates as $url) {
            $binary = $this->download($url);
            if ($binary === null) {
                continue;
            }

            try {
                $result = $this->telegramApi->requestMultipart('sendPhoto', array_merge($params, [
                    'chat_id' => $chatId,
                ]), [
                    'photo' => [
                        'contents' => $binary,
                        'filename' => $this->filenameFor($url, $binary),
                    ],
                ]);

                $messageId = (int) ($result['message_id'] ?? 0);

                return $messageId > 0 ? $messageId : 1;
            } catch (\Throwable $e) {
                Log::info('bot_product_photo_upload_failed', [
                    'url' => $url,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        // Last resort: let Telegram fetch a public HTTPS URL itself.
        foreach ($candidates as $url) {
            if (! str_starts_with($url, 'https://')) {
                continue;
            }

            try {
                $result = $this->telegram->sendPhoto($chatId, $url, $params);
                $messageId = (int) ($result['message_id'] ?? 0);

                return $messageId > 0 ? $messageId : 1;
            } catch (\Throwable $e) {
                Log::info('bot_product_photo_url_failed', [
                    'url' => $url,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $user
     * @return list<string>
     */
    public function candidateUrls(array $user): array
    {
        $raw = [];

        foreach (['avatar_url', 'avatar_url_core', 'avatar_path', 'avatar_ref'] as $key) {
            $value = $user[$key] ?? null;
            if (is_string($value) && $value !== '') {
                $raw[] = $value;
            }
        }

        $photos = $user['photos'] ?? [];
        if (is_array($photos)) {
            foreach ($photos as $photo) {
                if (! is_array($photo)) {
                    continue;
                }
                $url = $photo['url'] ?? null;
                if (is_string($url) && $url !== '') {
                    $raw[] = $url;
                }
            }
        }

        $expanded = [];
        foreach ($raw as $value) {
            foreach ($this->expandFetchUrls($value) as $url) {
                $expanded[$url] = true;
            }
        }

        return array_keys($expanded);
    }

    /**
     * @return list<string>
     */
    private function expandFetchUrls(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return [];
        }

        $coreBase = NahsenasCoreUrl::s2sBaseUrl();
        $assetBase = rtrim((string) (config('nahsenas.core_asset_url') ?: $coreBase), '/');

        if (! str_starts_with($value, 'http://') && ! str_starts_with($value, 'https://')) {
            $path = ltrim($value, '/');
            if (! str_starts_with($path, 'storage/')) {
                $path = 'storage/'.$path;
            }

            return array_values(array_unique(array_filter([
                $coreBase !== '' ? $coreBase.'/'.$path : null,
                $assetBase !== '' && $assetBase !== $coreBase ? $assetBase.'/'.$path : null,
            ])));
        }

        $urls = [$value];

        // Prefer Core origin for server-side fetch (asset URL may be browser-only / CDN).
        $rewritten = $this->rewriteHostToBase($value, $coreBase);
        if ($rewritten !== null && $rewritten !== $value) {
            array_unshift($urls, $rewritten);
        }

        return array_values(array_unique($urls));
    }

    private function rewriteHostToBase(string $url, string $base): ?string
    {
        if ($base === '') {
            return null;
        }

        $parsed = parse_url($url);
        $baseParsed = parse_url($base);
        if (! is_array($parsed) || ! is_array($baseParsed)) {
            return null;
        }

        $path = $parsed['path'] ?? '';
        if ($path === '') {
            return null;
        }

        $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';

        return $base.$path.$query;
    }

    private function download(string $url): ?string
    {
        try {
            $response = CoreProxy::apply(
                Http::timeout(20)
                    ->withHeaders(['Accept' => 'image/*,*/*'])
            )->get($url);

            if (! $response->successful()) {
                Log::info('bot_product_photo_download_failed', [
                    'url' => $url,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $body = $response->body();
            if ($body === '' || strlen($body) > self::MAX_BYTES) {
                return null;
            }

            if (! $this->looksLikeImage($body)) {
                Log::info('bot_product_photo_not_image', ['url' => $url]);

                return null;
            }

            return $body;
        } catch (\Throwable $e) {
            Log::info('bot_product_photo_download_failed', [
                'url' => $url,
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function looksLikeImage(string $binary): bool
    {
        if (str_starts_with($binary, "\xFF\xD8\xFF")) {
            return true; // jpeg
        }
        if (str_starts_with($binary, "\x89PNG\r\n\x1A\n")) {
            return true; // png
        }
        if (str_starts_with($binary, 'GIF8')) {
            return true;
        }
        if (str_starts_with($binary, 'RIFF') && str_contains(substr($binary, 0, 16), 'WEBP')) {
            return true;
        }

        return false;
    }

    private function filenameFor(string $url, string $binary): string
    {
        if (str_starts_with($binary, "\xFF\xD8\xFF")) {
            return 'avatar.jpg';
        }
        if (str_starts_with($binary, "\x89PNG\r\n\x1A\n")) {
            return 'avatar.png';
        }
        if (str_starts_with($binary, 'GIF8')) {
            return 'avatar.gif';
        }
        if (str_starts_with($binary, 'RIFF')) {
            return 'avatar.webp';
        }

        $path = parse_url($url, PHP_URL_PATH);
        $base = is_string($path) ? basename($path) : '';
        if ($base !== '' && str_contains($base, '.')) {
            return $base;
        }

        return 'avatar.jpg';
    }
}
