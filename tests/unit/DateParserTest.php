<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/std/date_format.inc.php';

final class DateParserTest extends TestCase
{
    public static function dates(): array
    {
        return [
            ['2026-12-31', '2026-12-31'],
            ['2026-12-31 14:05:00', '2026-12-31'],
            ['Thu, 31.12.2026', '2026-12-31'],
            ['Do, 31.12.2026', '2026-12-31'],
            ['1.2.2026', '2026-02-01'],
            ['2024-02-29', '2024-02-29'],
            ['2026-02-29', null],
            ['12.31.2026', null],
            ['0000-00-00', null],
            ['20261-12-31', null],
            ["2026-12-31'; DROP TABLE x", '2026-12-31'],
            ['tomorrow', null],
            ['', null],
            [null, null],
        ];
    }

    #[DataProvider('dates')]
    public function testDate(?string $text, ?string $expected): void
    {
        self::assertSame($expected, parseDate($text));
    }

    public static function times(): array
    {
        return [
            ['14:05', '2026-12-31 14:05:00'],
            ['9:5', '2026-12-31 09:05:00'],
            ['23:59:59', '2026-12-31 23:59:59'],
            ['24:00', null],
            ['12:60', null],
            ['12', null],
            ['2 pm', null],
        ];
    }

    #[DataProvider('times')]
    public function testTime(string $time, ?string $expected): void
    {
        self::assertSame($expected, parseDateTime('2026-12-31', $time));
        self::assertNull(parseDateTime('-', $time));
    }

    public function testEmpty(): void
    {
        foreach (['', '-', ' ', '0000-00-00', null] as $text) {
            self::assertTrue(isEmptyDate($text));
        }
        self::assertFalse(isEmptyDate('2026-12-31'));
    }
}
