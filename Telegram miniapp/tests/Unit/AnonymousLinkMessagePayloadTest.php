<?php

namespace Tests\Unit;

use App\DTO\AnonymousLink\AnonymousLinkMessagePayload;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AnonymousLinkMessagePayloadTest extends TestCase
{
    #[Test]
    public function from_text_builds_text_payload(): void
    {
        $payload = AnonymousLinkMessagePayload::fromText('سلام');

        $this->assertSame([
            'content_type' => 'Text',
            'body' => 'سلام',
        ], $payload->toArray());
    }

    #[Test]
    public function from_text_rejects_empty_body(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AnonymousLinkMessagePayload::fromText('   ');
    }

    #[Test]
    public function from_media_builds_media_payload_without_caption(): void
    {
        $payload = AnonymousLinkMessagePayload::fromMedia('chat_media/uuid.jpg', 'Image');

        $this->assertSame([
            'content_type' => 'Media',
            'media_ref' => 'chat_media/uuid.jpg',
            'media_kind' => 'Image',
        ], $payload->toArray());
    }

    #[Test]
    public function from_media_includes_optional_caption(): void
    {
        $payload = AnonymousLinkMessagePayload::fromMedia('chat_media/uuid.jpg', 'Image', 'توضیح');

        $this->assertSame([
            'content_type' => 'Media',
            'media_ref' => 'chat_media/uuid.jpg',
            'media_kind' => 'Image',
            'body' => 'توضیح',
        ], $payload->toArray());
    }

    #[Test]
    public function from_media_rejects_invalid_kind(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AnonymousLinkMessagePayload::fromMedia('chat_media/uuid.jpg', 'Sticker');
    }

    #[Test]
    public function from_media_rejects_empty_media_ref(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AnonymousLinkMessagePayload::fromMedia('', 'Image');
    }

    #[Test]
    public function from_array_supports_text_and_media(): void
    {
        $text = AnonymousLinkMessagePayload::fromArray([
            'content_type' => 'Text',
            'body' => 'hello',
        ]);

        $media = AnonymousLinkMessagePayload::fromArray([
            'content_type' => 'Media',
            'media_ref' => 'chat_media/a.mp3',
            'media_kind' => 'Voice',
        ]);

        $this->assertSame('Text', $text->toArray()['content_type']);
        $this->assertSame('Voice', $media->toArray()['media_kind']);
    }

    #[Test]
    public function from_array_rejects_unknown_content_type(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AnonymousLinkMessagePayload::fromArray(['content_type' => 'System']);
    }
}
