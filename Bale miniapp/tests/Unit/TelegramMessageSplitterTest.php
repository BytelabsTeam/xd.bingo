<?php

namespace Tests\Unit;

use App\Services\Telegram\TelegramMessageSplitter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TelegramMessageSplitterTest extends TestCase
{
    #[Test]
    public function it_splits_long_messages_at_4096_characters(): void
    {
        $splitter = new TelegramMessageSplitter(4096);
        $text = str_repeat('ا', 5000);

        $chunks = $splitter->split($text);

        $this->assertCount(2, $chunks);
        $this->assertSame(4096, mb_strlen($chunks[0]));
        $this->assertSame(904, mb_strlen($chunks[1]));
    }

    #[Test]
    public function it_returns_empty_array_for_blank_text(): void
    {
        $splitter = new TelegramMessageSplitter();

        $this->assertSame([], $splitter->split('   '));
    }
}
