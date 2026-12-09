<?php

namespace Tests\Unit;

use App\Contracts\Core\AnonymousLinkClientInterface;
use App\Contracts\Core\ChatClientInterface;
use App\DTO\AnonymousLink\AnonymousLinkMessagePayload;
use App\Services\MiniApp\AnonymousLink\AnonymousLinkService;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AnonymousLinkServiceTest extends TestCase
{
    #[Test]
    public function send_merges_slug_and_message_payload_and_passes_external_user_id(): void
    {
        $message = AnonymousLinkMessagePayload::fromText('سلام');

        $client = $this->createMock(AnonymousLinkClientInterface::class);
        $client->expects($this->once())
            ->method('anonymousLinkSend')
            ->with(
                ['slug' => 'abc123', 'content_type' => 'Text', 'body' => 'سلام'],
                'user-1',
            )
            ->willReturn(['message_id' => 10]);

        $service = new AnonymousLinkService($client, $this->createMock(ChatClientInterface::class));

        $result = $service->send('abc123', $message, 'user-1');

        $this->assertSame(10, $result['message_id']);
    }

    #[Test]
    public function send_allows_guest_send_without_external_user_id(): void
    {
        $message = AnonymousLinkMessagePayload::fromText('guest message');

        $client = $this->createMock(AnonymousLinkClientInterface::class);
        $client->expects($this->once())
            ->method('anonymousLinkSend')
            ->with(
                ['slug' => 'slug-x', 'content_type' => 'Text', 'body' => 'guest message'],
                null,
            )
            ->willReturn(['message_id' => 11]);

        $service = new AnonymousLinkService($client, $this->createMock(ChatClientInterface::class));

        $service->send('slug-x', $message);
    }

    #[Test]
    public function reply_delegates_payload_to_client(): void
    {
        $message = AnonymousLinkMessagePayload::fromMedia('chat_media/x.jpg', 'Image', 'caption');

        $client = $this->createMock(AnonymousLinkClientInterface::class);
        $client->expects($this->once())
            ->method('anonymousLinkReply')
            ->with('user-2', 7, [
                'content_type' => 'Media',
                'media_ref' => 'chat_media/x.jpg',
                'media_kind' => 'Image',
                'body' => 'caption',
            ])
            ->willReturn(['message_id' => 12]);

        $service = new AnonymousLinkService($client, $this->createMock(ChatClientInterface::class));

        $result = $service->reply('user-2', 7, $message);

        $this->assertSame(12, $result['message_id']);
    }

    #[Test]
    public function upload_media_delegates_to_chat_client(): void
    {
        $file = UploadedFile::fake()->image('photo.jpg');

        $chat = $this->createMock(ChatClientInterface::class);
        $chat->expects($this->once())
            ->method('uploadChatMedia')
            ->willReturn(['media_ref' => 'chat_media/photo.jpg', 'media_kind' => 'Image']);

        $service = new AnonymousLinkService($this->createMock(AnonymousLinkClientInterface::class), $chat);

        $result = $service->uploadMedia('user-3', $file, 'Image');

        $this->assertSame('chat_media/photo.jpg', $result['media_ref']);
    }

    #[Test]
    public function block_and_unblock_delegate_to_client(): void
    {
        $client = $this->createMock(AnonymousLinkClientInterface::class);
        $client->expects($this->once())
            ->method('anonymousLinkBlock')
            ->with('user-4', 'anon:sender-1')
            ->willReturn(['blocked' => true]);
        $client->expects($this->once())
            ->method('anonymousLinkUnblock')
            ->with('user-4', 'anon:sender-1');

        $service = new AnonymousLinkService($client, $this->createMock(ChatClientInterface::class));

        $this->assertSame(['blocked' => true], $service->block('user-4', 'anon:sender-1'));
        $service->unblock('user-4', 'anon:sender-1');
    }
}
