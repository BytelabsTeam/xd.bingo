<?php

namespace Tests\Unit\Services\Ai\Onboarding;

use App\Services\Ai\Onboarding\Support\OnboardingMessageHelpers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OnboardingMessageHelpersTagAckTest extends TestCase
{
    #[DataProvider('genericAckProvider')]
    public function test_detects_generic_tag_acks(string $message, bool $expected): void
    {
        $helpers = app(OnboardingMessageHelpers::class);

        $this->assertSame($expected, $helpers->isGenericTagAck($message), $message);
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function genericAckProvider(): array
    {
        return [
            'bashe' => ['باشه', true],
            'ok' => ['ok', true],
            'OK upper' => ['OK', true],
            'yes' => ['بله', true],
            'are' => ['آره', true],
            'doroste' => ['درسته', true],
            'no' => ['خیر', true],
            'chip multiline' => ["شوخ‌طبع باشه\nاهل ورزش و روتین باشه", false],
            'real answer' => ['آدم اجتماعی و پرانرژی‌ام', false],
            'empty' => ['', false],
            'custom sentence with bashe word' => ['باشه دیگه بریم سراغ ظاهر', false],
        ];
    }

    #[DataProvider('yesNoProvider')]
    public function test_parse_yes_no_accepts_persian_confirmations(string $message, ?string $expected): void
    {
        $helpers = app(OnboardingMessageHelpers::class);

        $this->assertSame($expected, $helpers->parseYesNo($message), $message);
    }

    /** @return array<string, array{0: string, 1: ?string}> */
    public static function yesNoProvider(): array
    {
        return [
            'bale' => ['بله', 'yes'],
            'are' => ['آره', 'yes'],
            'are without madda' => ['اره', 'yes'],
            'doroste' => ['درسته', 'yes'],
            'dorost' => ['درست', 'yes'],
            'doroste with punctuation' => ['درسته!', 'yes'],
            'no' => ['نه', 'no'],
            'city name' => ['تهران', null],
        ];
    }
}
