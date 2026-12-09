<?php

namespace Tests\Unit;

use App\DTO\Telegram\TelegramProfilePhoto;
use App\Services\Telegram\FakeTelegramProfilePhotoProvider;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FakeTelegramProfilePhotoProviderTest extends TestCase
{
    #[Test]
    public function it_returns_a_deterministic_stub_photo_without_any_network_call(): void
    {
        Http::fake(); // any HTTP call here would be a bug — fail loudly if one happens.
        Http::preventStrayRequests();

        $provider = new FakeTelegramProfilePhotoProvider;
        $photo = $provider->fetch('123456');

        $this->assertInstanceOf(TelegramProfilePhoto::class, $photo);
        $this->assertNotEmpty($photo->contents);
        $this->assertSame('image/png', $photo->mimeType);
        $this->assertStringContainsString('123456', $photo->fileName);

        Http::assertNothingSent();
    }

    #[Test]
    public function it_returns_the_same_stub_bytes_for_every_user(): void
    {
        $provider = new FakeTelegramProfilePhotoProvider;

        $first = $provider->fetch('111');
        $second = $provider->fetch('222');

        $this->assertSame($first->contents, $second->contents);
        $this->assertNotSame($first->fileName, $second->fileName);
    }
}
