<?php

namespace App\DTO\AnonymousLink;

use App\Enums\MessageContentType;
use InvalidArgumentException;

final class AnonymousLinkMessagePayload
{
    private const MEDIA_KINDS = ['Image', 'Voice', 'Video', 'Document'];

    private function __construct(
        private readonly MessageContentType $contentType,
        private readonly ?string $body,
        private readonly ?string $mediaRef,
        private readonly ?string $mediaKind,
    ) {}

    public static function fromText(string $body): self
    {
        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('متن پیام نمی‌تواند خالی باشد.');
        }

        return new self(MessageContentType::Text, $body, null, null);
    }

    public static function fromMedia(string $mediaRef, string $mediaKind, ?string $caption = null): self
    {
        $mediaRef = trim($mediaRef);
        $mediaKind = trim($mediaKind);

        if ($mediaRef === '') {
            throw new InvalidArgumentException('media_ref الزامی است.');
        }

        if (! in_array($mediaKind, self::MEDIA_KINDS, true)) {
            throw new InvalidArgumentException('media_kind نامعتبر است.');
        }

        $caption = $caption !== null ? trim($caption) : null;

        return new self(
            MessageContentType::Media,
            $caption !== '' ? $caption : null,
            $mediaRef,
            $mediaKind,
        );
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        $contentType = (string) ($input['content_type'] ?? '');

        return match ($contentType) {
            MessageContentType::Text->value => self::fromText((string) ($input['body'] ?? '')),
            MessageContentType::Media->value => self::fromMedia(
                (string) ($input['media_ref'] ?? ''),
                (string) ($input['media_kind'] ?? ''),
                isset($input['body']) ? (string) $input['body'] : null,
            ),
            default => throw new InvalidArgumentException('content_type نامعتبر است.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $payload = ['content_type' => $this->contentType->value];

        if ($this->contentType === MessageContentType::Text) {
            $payload['body'] = $this->body;

            return $payload;
        }

        $payload['media_ref'] = $this->mediaRef;
        $payload['media_kind'] = $this->mediaKind;

        if ($this->body !== null) {
            $payload['body'] = $this->body;
        }

        return $payload;
    }
}
