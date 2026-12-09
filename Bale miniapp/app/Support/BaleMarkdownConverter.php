<?php

namespace App\Support;

/**
 * Converts bot HTML (Telegram parse_mode=HTML) to Bale Markdown.
 * Bale sendMessage has no parse_mode; formatting uses *bold* / _italic_ / [text](url).
 */
class BaleMarkdownConverter
{
    public static function fromHtml(string $html): string
    {
        $text = $html;

        $text = preg_replace('#<blockquote>(.*?)</blockquote>#is', '«$1»', $text) ?? $text;
        $text = preg_replace('#<(b|strong)>(.*?)</\1>#is', ' *$2* ', $text) ?? $text;
        $text = preg_replace('#<(i|em)>(.*?)</\1>#is', ' _$2_ ', $text) ?? $text;
        $text = preg_replace('#<a href="([^"]+)">(.*?)</a>#is', '[$2]($1)', $text) ?? $text;
        $text = preg_replace('#<code>(.*?)</code>#is', '$1', $text) ?? $text;
        $text = preg_replace('#<br\s*/?>#i', "\n", $text) ?? $text;

        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+\n/', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }
}
