<?php

namespace Tests\Unit;

use App\Services\Telegram\TelegramUpdateParser;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\TelegramTestHelpers;
use Tests\TestCase;

class TelegramUpdateParserTest extends TestCase
{
    use TelegramTestHelpers;

    #[Test]
    public function it_parses_private_message_updates(): void
    {
        $parser = new TelegramUpdateParser();
        $update = $parser->parse($this->telegramMessageUpdate(1, '12345', '/start slug123'));

        $this->assertNotNull($update);
        $this->assertSame('12345', $update->externalUserId);
        $this->assertSame('slug123', $update->startPayload);
    }

    #[Test]
    public function it_ignores_group_messages(): void
    {
        $parser = new TelegramUpdateParser();
        $update = $parser->parse([
            'update_id' => 2,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => 1],
                'chat' => ['id' => -100, 'type' => 'supergroup'],
                'text' => 'hello',
            ],
        ]);

        $this->assertNull($update);
    }

    #[Test]
    public function it_parses_photo_messages_without_flagging_unsupported_media(): void
    {
        $parser = new TelegramUpdateParser();
        $update = $parser->parse([
            'update_id' => 3,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => 99],
                'chat' => ['id' => 99, 'type' => 'private'],
                'photo' => [
                    ['file_id' => 'small', 'width' => 90, 'height' => 90],
                    ['file_id' => 'large', 'width' => 800, 'height' => 800],
                ],
            ],
        ]);

        $this->assertFalse($update?->hasUnsupportedMedia);
        $this->assertSame('large', $update?->photoFileId);
        $this->assertSame('large', $update?->mediaFileId);
        $this->assertSame(\App\Enums\MediaKind::Image, $update?->mediaKind);
        $this->assertNull($update?->caption);
    }

    #[Test]
    public function it_flags_unsupported_media(): void
    {
        $parser = new TelegramUpdateParser();
        $update = $parser->parse([
            'update_id' => 3,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => 99],
                'chat' => ['id' => 99, 'type' => 'private'],
                'sticker' => ['file_id' => 'abc'],
            ],
        ]);

        $this->assertTrue($update?->hasUnsupportedMedia);
        $this->assertNull($update?->mediaFileId);
    }

    #[Test]
    public function it_parses_voice_as_supported_media(): void
    {
        $parser = new TelegramUpdateParser();
        $update = $parser->parse([
            'update_id' => 9,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => 99],
                'chat' => ['id' => 99, 'type' => 'private'],
                'voice' => ['file_id' => 'voice-1', 'duration' => 3],
            ],
        ]);

        $this->assertFalse($update?->hasUnsupportedMedia);
        $this->assertSame('voice-1', $update?->mediaFileId);
        $this->assertSame(\App\Enums\MediaKind::Voice, $update?->mediaKind);
    }

    #[Test]
    public function it_parses_callback_query_in_private_chat(): void
    {
        $parser = new TelegramUpdateParser();
        $update = $parser->parse($this->telegramCallbackUpdate(4, '55', 'rm:join:Anyone'));

        $this->assertNotNull($update);
        $this->assertSame('callback_query', $update->type);
        $this->assertSame('rm:join:Anyone', $update->callbackData);
        $this->assertSame('cb-1', $update->callbackQueryId);
    }

    #[Test]
    public function it_ignores_group_callback_queries(): void
    {
        $parser = new TelegramUpdateParser();
        $update = $parser->parse($this->telegramCallbackInGroupUpdate(5, '55'));

        $this->assertNull($update);
    }

    #[Test]
    public function it_parses_start_without_payload(): void
    {
        $parser = new TelegramUpdateParser();
        $update = $parser->parse($this->telegramMessageUpdate(6, '66', '/start'));

        $this->assertNotNull($update);
        $this->assertNull($update->startPayload);
    }

    #[Test]
    public function it_parses_photo_with_caption(): void
    {
        $parser = new TelegramUpdateParser();
        $update = $parser->parse([
            'update_id' => 7,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => 99],
                'chat' => ['id' => 99, 'type' => 'private'],
                'photo' => [['file_id' => 'abc']],
                'caption' => 'photo caption',
            ],
        ]);

        $this->assertFalse($update?->hasUnsupportedMedia);
        $this->assertSame('abc', $update?->photoFileId);
        $this->assertSame('abc', $update?->mediaFileId);
        $this->assertSame(\App\Enums\MediaKind::Image, $update?->mediaKind);
        $this->assertSame('photo caption', $update?->caption);
        $this->assertNull($update?->text);
    }

    #[Test]
    public function it_parses_reply_to_message_id(): void
    {
        $parser = new TelegramUpdateParser();
        $update = $parser->parse([
            'update_id' => 8,
            'message' => [
                'message_id' => 12,
                'from' => ['id' => 77],
                'chat' => ['id' => 77, 'type' => 'private'],
                'text' => 'reply text',
                'reply_to_message' => [
                    'message_id' => 500,
                    'text' => 'parent',
                ],
            ],
        ]);

        $this->assertNotNull($update);
        $this->assertSame(500, $update->replyToMessageId);
    }
}
