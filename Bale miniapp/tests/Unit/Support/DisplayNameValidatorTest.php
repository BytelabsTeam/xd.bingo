<?php

namespace Tests\Unit\Support;

use App\Support\DisplayNameValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayNameValidatorTest extends TestCase
{
    #[Test]
    #[DataProvider('validNames')]
    public function it_accepts_persian_and_english_letters(string $name): void
    {
        $result = DisplayNameValidator::validate($name);

        $this->assertTrue($result['ok']);
        $this->assertSame(trim($name), $result['value']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validNames(): array
    {
        return [
            'persian' => ['سارا'],
            'english' => ['Hassan'],
            'trimmed' => ['  Ali  '],
            'persian short ok' => ['علی'],
        ];
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function it_rejects_non_letter_names(string $name, string $message): void
    {
        $result = DisplayNameValidator::validate($name);

        $this->assertFalse($result['ok']);
        $this->assertSame($message, $result['message']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidNames(): array
    {
        return [
            'too short' => ['اب', DisplayNameValidator::MIN_LENGTH_MESSAGE],
            'space' => ['علی رضا', DisplayNameValidator::LETTERS_ONLY_MESSAGE],
            'dot' => ['Ali.Reza', DisplayNameValidator::LETTERS_ONLY_MESSAGE],
            'digit' => ['Ali123', DisplayNameValidator::LETTERS_ONLY_MESSAGE],
            'emoji' => ['Sara😊', DisplayNameValidator::LETTERS_ONLY_MESSAGE],
            'zwnj' => ["می\u{200C}خواهم", DisplayNameValidator::LETTERS_ONLY_MESSAGE],
        ];
    }

    #[Test]
    public function assert_valid_throws_on_invalid_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(DisplayNameValidator::LETTERS_ONLY_MESSAGE);

        DisplayNameValidator::assertValid('Ali Reza');
    }
}
