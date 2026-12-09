<?php

namespace App\Services\Telegram;

use App\Contracts\Telegram\TelegramApiClientInterface;
use App\DTO\Telegram\TelegramDownloadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Downloads an arbitrary Bot API file by file_id (getFile + file path fetch).
 */
class TelegramFileDownloader
{
    public function __construct(
        private readonly TelegramApiClientInterface $api,
    ) {}

    public function download(string $fileId, ?string $fallbackFileName = null): ?TelegramDownloadedFile
    {
        $filePath = $this->resolveFilePath($fileId);

        if ($filePath === null) {
            return null;
        }

        $token = (string) config('telegram.bot_token');
        $baseUrl = rtrim((string) config('telegram.api_base_url'), '/');

        try {
            $response = Http::timeout(30)->get("{$baseUrl}/file/bot{$token}/{$filePath}");
        } catch (\Throwable $e) {
            Log::warning('Telegram file download failed', ['message' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $contentType = $response->header('Content-Type');
        $fileName = $fallbackFileName !== null && $fallbackFileName !== ''
            ? $fallbackFileName
            : basename($filePath);

        return new TelegramDownloadedFile(
            contents: $response->body(),
            mimeType: is_string($contentType) && $contentType !== '' ? $contentType : 'application/octet-stream',
            fileName: $fileName,
        );
    }

    private function resolveFilePath(string $fileId): ?string
    {
        try {
            $file = $this->api->request('getFile', ['file_id' => $fileId]);
        } catch (\Throwable $e) {
            Log::warning('Telegram getFile failed', ['message' => $e->getMessage()]);

            return null;
        }

        $filePath = $file['file_path'] ?? null;

        return is_string($filePath) && $filePath !== '' ? $filePath : null;
    }
}
