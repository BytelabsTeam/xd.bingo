<?php

namespace App\Contracts\Telegram;

interface TelegramApiClientInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function request(string $method, array $params = []): array;

    /**
     * Multipart Bot API call (e.g. upload a photo by file contents).
     *
     * @param  array<string, mixed>  $params  Nested arrays are JSON-encoded for Telegram.
     * @param  array<string, array{contents: string, filename: string}>  $files  Field name → file payload.
     * @return array<string, mixed>
     */
    public function requestMultipart(string $method, array $params = [], array $files = []): array;
}
