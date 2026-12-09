<?php

namespace App\Services\Core\Transport;

use App\Contracts\Core\CoreHttpClientInterface;
use App\DTO\Integration\IntegrationMemberSyncData;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\CoreApiException;
use App\Exceptions\FeatureDisabledException;
use App\Exceptions\PlanGateException;
use App\Support\NahsenasCoreUrl;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class CoreHttpClient implements CoreHttpClientInterface
{
    /**
     * @param  array<string, mixed>|null  $body
     * @param  array<string, mixed>  $query
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function memberRequest(
        string $method,
        string $path,
        string $externalUserId,
        ?array $body = null,
        array $query = [],
        ?IntegrationMemberSyncData $sync = null,
        array $headers = [],
    ): array {
        $payload = $body ?? [];

        if ($sync !== null && $sync->toArray() !== []) {
            $payload = array_merge($payload, ['member_sync' => $sync->toArray()]);
        }

        return $this->request($method, $path, $payload !== [] ? $payload : null, $externalUserId, $query, $headers);
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @param  array<string, mixed>  $query
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function request(
        string $method,
        string $path,
        ?array $body = null,
        ?string $externalUserId = null,
        array $query = [],
        array $headers = [],
    ): array {
        return $this->decodeWithRetry(function () use ($method, $path, $body, $externalUserId, $query, $headers): Response {
            $client = $this->client($externalUserId, $headers);

            return match (strtoupper($method)) {
                'GET' => $body !== null && $body !== []
                    ? $client->withBody(json_encode($body), 'application/json')->get($path, $query)
                    : $client->get($path, $query),
                'POST' => $client->post($path, $body ?? []),
                'PUT' => $client->put($path, $body ?? []),
                'DELETE' => $client->delete($path, $body ?? []),
                default => throw new CoreApiException("Unsupported HTTP method: {$method}", 500),
            };
        });
    }

    /**
     * @param  array<string, string>  $fields
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function memberMultipartRequest(
        string $method,
        string $path,
        string $externalUserId,
        string $fileField,
        mixed $fileContents,
        string $fileName,
        array $fields = [],
        array $headers = [],
        ?string $mimeType = null,
    ): array {
        // Do not chain asJson() before multipart — it can prevent the file part
        // from reaching Core (same pattern as ProfilePhotoService photo uploads).
        $client = $this->multipartClient($externalUserId, $headers);

        $attachHeaders = $mimeType !== null ? ['Content-Type' => $mimeType] : [];
        $client = $client->attach($fileField, $fileContents, $fileName, $attachHeaders);

        $response = match (strtoupper($method)) {
            'POST' => $client->post($path, $fields),
            'PUT' => $client->put($path, $fields),
            default => throw new CoreApiException("Unsupported multipart HTTP method: {$method}", 500),
        };

        return $this->decode($response);
    }

    /**
     * @param  list<array{contents: mixed, fileName: string, mimeType?: string|null}>  $files
     * @param  array<string, string>  $fields
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function memberMultipartFilesRequest(
        string $method,
        string $path,
        string $externalUserId,
        string $fileField,
        array $files,
        array $fields = [],
        array $headers = [],
    ): array {
        // Do not chain asJson() before multipart — it can prevent the file parts
        // from reaching Core (same pattern as memberMultipartRequest above).
        $client = $this->multipartClient($externalUserId, $headers);

        // Attach every file under the same repeated field name (e.g. `photos[]`)
        // so Core receives them as a single array of uploads.
        foreach ($files as $file) {
            $mimeType = $file['mimeType'] ?? null;
            $attachHeaders = $mimeType !== null ? ['Content-Type' => $mimeType] : [];
            $client = $client->attach($fileField, $file['contents'], $file['fileName'], $attachHeaders);
        }

        $response = match (strtoupper($method)) {
            'POST' => $client->post($path, $fields),
            'PUT' => $client->put($path, $fields),
            default => throw new CoreApiException("Unsupported multipart HTTP method: {$method}", 500),
        };

        return $this->decode($response);
    }

    /**
     * Run a Core call, transparently retrying the transient transaction races
     * core surfaces under concurrency (it stamps `user_platforms.last_seen_at`
     * on every acting-user request — parallel calls collide with MariaDB error
     * 1020 "Record has changed… try restarting transaction", and occasionally a
     * deadlock / lock-wait timeout). These are safe to retry.
     *
     * @param  callable(): Response  $send
     * @return array<string, mixed>
     */
    private function decodeWithRetry(callable $send, int $maxAttempts = 3): array
    {
        $attempt = 0;

        while (true) {
            $attempt++;
            $response = $send();

            if ($response->successful() || $attempt >= $maxAttempts || ! $this->isTransient($response)) {
                return $this->decode($response);
            }

            // Brief backoff before retrying (150ms, 300ms, …).
            usleep(150_000 * $attempt);
        }
    }

    private function isTransient(Response $response): bool
    {
        if ($response->status() < 500) {
            return false;
        }

        $body = (string) $response->body();

        foreach (['Record has changed', 'try restarting transaction', 'Deadlock', 'Lock wait timeout'] as $needle) {
            if (stripos($body, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    protected function client(?string $externalUserId = null, array $extraHeaders = []): PendingRequest
    {
        $headers = [
            'Accept' => 'application/json',
        ];

        $secret = config('nahsenas.integration_secret');

        if ($secret) {
            $headers['Authorization'] = 'Bearer '.$secret;
        }

        if ($externalUserId !== null) {
            $headers['X-Acting-External-User-Id'] = $externalUserId;
        }

        $contractVersion = config('nahsenas.contract_version');

        if ($contractVersion) {
            $headers['X-Contract-Version'] = (string) $contractVersion;
        }

        $headers = array_merge($headers, $extraHeaders);

        return CoreProxy::apply(
            Http::baseUrl(NahsenasCoreUrl::s2sBaseUrl())
                ->timeout((int) config('nahsenas.http_timeout', 30))
                ->acceptJson()
                ->asJson()
                ->withHeaders($headers)
        );
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    protected function multipartClient(?string $externalUserId = null, array $extraHeaders = []): PendingRequest
    {
        $headers = [
            'Accept' => 'application/json',
        ];

        $secret = config('nahsenas.integration_secret');

        if ($secret) {
            $headers['Authorization'] = 'Bearer '.$secret;
        }

        if ($externalUserId !== null) {
            $headers['X-Acting-External-User-Id'] = $externalUserId;
        }

        $contractVersion = config('nahsenas.contract_version');

        if ($contractVersion) {
            $headers['X-Contract-Version'] = (string) $contractVersion;
        }

        $headers = array_merge($headers, $extraHeaders);

        return CoreProxy::apply(
            Http::baseUrl(NahsenasCoreUrl::s2sBaseUrl())
                ->timeout((int) config('nahsenas.http_timeout', 30))
                ->acceptJson()
                ->withHeaders($headers)
        );
    }

    /** @return array<string, mixed> */
    protected function decode(Response $response): array
    {
        $body = $response->json();

        if ($response->successful()) {
            return is_array($body) ? $body : [];
        }

        $message = is_array($body) ? (string) ($body['message'] ?? 'خطایی در سرور رخ داد') : 'خطایی در سرور رخ داد';

        if (is_array($body) && isset($body['errors']) && is_array($body['errors'])) {
            foreach ($body['errors'] as $fieldErrors) {
                if (is_array($fieldErrors) && isset($fieldErrors[0]) && is_string($fieldErrors[0]) && $fieldErrors[0] !== '') {
                    $message = $fieldErrors[0];
                    break;
                }
            }
        }

        if (is_array($body) && $this->isPlanGateError($response->status(), $body)) {
            throw new PlanGateException(
                errorCode: (string) ($body['code'] ?? 'plan.access_denied'),
                status: $response->status(),
                params: is_array($body['params'] ?? null) ? $body['params'] : [],
                message: $message,
            );
        }

        if ($response->status() === 422) {
            $code = is_array($body) ? ($body['code'] ?? null) : null;

            throw new BusinessRuleException(
                $message,
                is_string($code) && $code !== '' ? $code : null,
            );
        }

        if ($response->status() === 503 && is_array($body) && ($body['code'] ?? null) === 'feature.disabled') {
            $feature = (string) (($body['params']['feature'] ?? '') ?: '');

            throw new FeatureDisabledException(
                feature: $feature,
                message: $message,
            );
        }

        throw new CoreApiException($message, $response->status(), is_array($body) ? $body : null);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function isPlanGateError(int $status, array $body): bool
    {
        $code = $body['code'] ?? null;

        if (! is_string($code) || $code === '') {
            return false;
        }

        if ($status === 403 && $code === 'plan.access_denied') {
            return true;
        }

        if ($status === 429 && $code === 'plan.quota_exceeded') {
            return true;
        }

        return false;
    }
}
