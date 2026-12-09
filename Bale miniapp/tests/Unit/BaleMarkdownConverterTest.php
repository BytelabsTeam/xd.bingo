<?php

namespace Tests\Unit;

use App\Support\BaleMarkdownConverter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BaleMarkdownConverterTest extends TestCase
{
    #[Test]
    public function it_converts_html_blockquote_and_bold_to_bale_markdown(): void
    {
        $html = "Sina بهت پیام جدید ارسال کرده:\n<blockquote>Hello partner</blockquote>";

        $this->assertSame(
            "Sina بهت پیام جدید ارسال کرده:\n«Hello partner»",
            BaleMarkdownConverter::fromHtml($html),
        );
    }

    #[Test]
    public function it_converts_bold_with_spaces_required_by_bale(): void
    {
        $this->assertSame(
            'به  *XD*  خوش آمدی',
            BaleMarkdownConverter::fromHtml('به <b>XD</b> خوش آمدی'),
        );
    }
}
