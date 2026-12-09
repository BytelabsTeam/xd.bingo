<?php

namespace Tests\Unit;

use App\Services\Telegram\TelegramKeyboardBuilder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TelegramCallbackDataTest extends TestCase
{
    #[Test]
    public function it_rejects_callback_data_over_64_bytes(): void
    {
        $builder = new TelegramKeyboardBuilder();

        $this->expectException(\InvalidArgumentException::class);

        $builder->inlineKeyboard([[
            ['text' => 'btn', 'callback_data' => str_repeat('x', 65)],
        ]]);
    }

    #[Test]
    public function it_allows_compact_persian_safe_tokens(): void
    {
        $builder = new TelegramKeyboardBuilder();

        $keyboard = $builder->inlineKeyboard([[
            ['text' => 'بازگشت', 'callback_data' => 'nav:menu'],
        ]]);

        $this->assertSame('nav:menu', $keyboard['inline_keyboard'][0][0]['callback_data']);
    }
}
