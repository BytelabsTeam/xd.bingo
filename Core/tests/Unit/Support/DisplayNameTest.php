<?php

namespace Tests\Unit\Support;

use App\Support\DisplayName;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DisplayNameTest extends TestCase
{
    #[DataProvider('validNames')]
    public function test_accepts_persian_and_english_letter_names(string $name): void
    {
        $this->assertTrue(DisplayName::isValid($name));
    }

    #[DataProvider('invalidNames')]
    public function test_rejects_spaces_digits_symbols_and_short_names(string $name): void
    {
        $this->assertFalse(DisplayName::isValid($name));
    }

    #[DataProvider('validIgnoringSpaces')]
    public function test_scan_helper_ignores_spaces_but_keeps_charset_rules(string $name, bool $expected): void
    {
        $this->assertSame($expected, DisplayName::isValidIgnoringSpaces($name));
    }

    /** @return list<array{0: string}> */
    public static function validNames(): array
    {
        return [
            ['Ada'],
            ['سارا'],
            ['علی'],
            ['Maryam'],
            ['پژمان'],
            ['چنگیز'],
        ];
    }

    /** @return list<array{0: string}> */
    public static function invalidNames(): array
    {
        return [
            ['Ab'],
            ['Ali Reza'],
            ['Ali.'],
            ['Ali123'],
            ['علی!'],
            ['اسم.'],
            ['Ada_'],
            ['Ada-Lee'],
            ['علی‌رضا'],
            [''],
        ];
    }

    /** @return list<array{0: string, 1: bool}> */
    public static function validIgnoringSpaces(): array
    {
        return [
            ['Ada', true],
            ['Ali Reza', true],
            ['سارا نوری', true],
            ['Ali.', false],
            ['Ali123', false],
            ['علی!', false],
            ['Ab', false],
            ['A B', false],
            ['', false],
        ];
    }
}
