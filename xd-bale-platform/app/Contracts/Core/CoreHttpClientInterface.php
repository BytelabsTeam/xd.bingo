<?php

namespace App\Contracts\Core;

use App\DTO\Integration\IntegrationMemberSyncData;

interface CoreHttpClientInterface
{
    /**
     * @param  array<string, mixed>|null  $body
     * @param  array<string, mixed>  $query
     * @param  array<string, string>  $headers  Extra headers merged on top of the standard integration headers.
     * @return array<string, mixed>
     */
    public function request(
        string $method,
        string $path,
        ?array $body = null,
        ?string $externalUserId = null,
        array $query = [],
        array $headers = [],
    ): array;

    /**
     * @param  array<string, mixed>|null  $body
     * @param  array<string, mixed>  $query
     * @param  array<string, string>  $headers  Extra headers merged on top of the standard integration headers.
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
    ): array;

    /**
     * Multipart upload on behalf of a member (e.g. AI onboarding photos, avatar).
     *
     * @param  array<string, string>  $fields  Extra non-file form fields.
     * @param  array<string, string>  $headers  Extra headers merged on top of the standard integration headers.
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
    ): array;

    /**
     * Multipart upload of **several** files under one repeated array field (e.g.
     * AI onboarding's `photos[]`).
     *
     * @param  list<array{contents: mixed, fileName: string, mimeType?: string|null}>  $files
     * @param  array<string, string>  $fields  Extra non-file form fields.
     * @param  array<string, string>  $headers  Extra headers merged on top of the standard integration headers.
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
    ): array;
}
