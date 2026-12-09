<?php

namespace App\Services\Admin;

use App\Enums\IntegrationDeliveryStatus;
use App\Enums\MediaKind;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\Chat\ChatMediaService;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Support\ApiErrorCode;
use Illuminate\Http\UploadedFile;

class AdminMessageDeliveryService
{
    /** Longer TTL so bulk delivery jobs can finish before URLs expire. */
    private const BROADCAST_MEDIA_URL_TTL_SECONDS = 86_400;

    public function __construct(
        private readonly IntegrationEventDispatcher $events,
        private readonly ChatMediaService $chatMedia,
    ) {}

    /**
     * @return array{media_ref: string, media_kind: string, mime_type: string, size_bytes: int, media_url: string|null}
     */
    public function storeMedia(UploadedFile $file, User $uploader): array
    {
        $mime = (string) $file->getMimeType();
        $kind = str_starts_with($mime, 'video/') ? MediaKind::Video : MediaKind::Image;

        if (! str_starts_with($mime, 'image/') && ! str_starts_with($mime, 'video/')) {
            throw new BusinessRuleException(
                'Only image or video files are allowed.',
                ApiErrorCode::ChatMediaTypeNotAllowed,
            );
        }

        $stored = $this->chatMedia->store($file, $uploader, $kind);

        return [
            'media_ref' => $stored['media_ref'],
            'media_kind' => $stored['media_kind'],
            'mime_type' => $stored['mime_type'],
            'size_bytes' => $stored['size_bytes'],
            'media_url' => $this->chatMedia->signedUrlForKnownRef(
                $stored['media_ref'],
                self::BROADCAST_MEDIA_URL_TTL_SECONDS,
            ),
        ];
    }

    /**
     * @return array{body: string, media_kind?: string, media_url?: string, broadcast_id?: int}
     */
    public function buildPayload(
        string $body,
        ?string $mediaRef = null,
        ?int $broadcastId = null,
    ): array {
        $payload = ['body' => $body];

        if ($broadcastId !== null) {
            $payload['broadcast_id'] = $broadcastId;
        }

        if ($mediaRef !== null && $mediaRef !== '') {
            if (! $this->chatMedia->exists($mediaRef)) {
                throw new BusinessRuleException(
                    'Broadcast media was not found.',
                    ApiErrorCode::AdminBroadcastMediaNotFound,
                );
            }

            $mime = $this->chatMedia->mimeType($mediaRef) ?? '';
            $kind = str_starts_with($mime, 'video/') ? MediaKind::Video : MediaKind::Image;
            $url = $this->chatMedia->signedUrlForKnownRef($mediaRef, self::BROADCAST_MEDIA_URL_TTL_SECONDS);

            $payload['media_kind'] = $kind->value;
            if ($url !== null) {
                $payload['media_url'] = $url;
            }
        }

        return $payload;
    }

    /**
     * Deliver to the member's active messenger platform only.
     * Does not touch last_active_at.
     *
     * @return array{status: string}
     */
    public function sendToUser(
        User $user,
        string $body,
        ?string $mediaRef = null,
        ?int $broadcastId = null,
        bool $queueOnly = false,
        bool $throwOnFailure = true,
    ): array {
        $user->loadMissing('platforms');

        $active = $user->active_platform;
        if ($active === null || $active === Platform::Web) {
            if ($throwOnFailure) {
                throw new BusinessRuleException(
                    'Member has no active messenger platform to receive this message.',
                    ApiErrorCode::AdminMessageNoActivePlatform,
                );
            }

            return ['status' => IntegrationDeliveryStatus::Skipped->value];
        }

        $link = $user->platforms->first(
            static fn ($p): bool => $p->platform === $active,
        );

        if ($link === null) {
            if ($throwOnFailure) {
                throw new BusinessRuleException(
                    'Member has no active messenger platform to receive this message.',
                    ApiErrorCode::AdminMessageNoActivePlatform,
                );
            }

            return ['status' => IntegrationDeliveryStatus::Skipped->value];
        }

        $payload = $this->buildPayload($body, $mediaRef, $broadcastId);
        $result = $this->events->dispatchWebhookToActivePlatform(
            $user,
            MemberEventType::AdminMessage,
            $payload,
            queueOnly: $queueOnly,
        );

        if ($throwOnFailure && $result->status === IntegrationDeliveryStatus::Skipped) {
            throw new BusinessRuleException(
                'Could not deliver the message to the member platform.',
                ApiErrorCode::AdminMessageDeliveryFailed,
            );
        }

        return ['status' => $result->status->value];
    }

    public function isSuccessfulDelivery(string $status): bool
    {
        return in_array($status, [
            IntegrationDeliveryStatus::Delivered->value,
            IntegrationDeliveryStatus::Queued->value,
            IntegrationDeliveryStatus::QueuedForRetry->value,
        ], true);
    }
}
