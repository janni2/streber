<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/std/date_format.inc.php';

final class DateFormatTest extends TestCase
{
    public function testDaysBetween(): void
    {
        self::assertSame(0, getDaysBetween('2026-12-31', '2026-12-31'));
        self::assertSame(1, getDaysBetween('2026-12-31', '2027-01-01'));
        self::assertSame(-2, getDaysBetween('2028-03-01', '2028-02-28'));
        self::assertSame(365, getDaysBetween('2026-03-01', '2027-03-01'));
    }

    private const TIME = 1772662025;    // Wed 2026-03-04 22:07:05 GMT

    /** formats of the language files */
    public static function formats(): array
    {
        return [
            ['%b %e, %Y', 'Mar 4, 2026'],
            ['%I:%M%P', '10:07pm'],
            ['%a %b %e, %Y %H:%M', 'Wed Mar 4, 2026 22:07'],
            ['%Y-%m-%d', '2026-03-04'],
            ['%a %e %b del %Y a las %H:%M hrs', 'Wed 4 Mar del 2026 a las 22:07 hrs'],
            ['%A, %B %e', 'Wednesday, March 4'],
            ['100%% %q', '100% %q'],
        ];
    }

    #[DataProvider('formats')]
    public function testFormat(string $format, string $expected): void
    {
        self::assertSame($expected, formatGmtTime($format, self::TIME));
    }

    public function testNamesAreTranslated(): void
    {
        if (!class_exists('IntlDateFormatter')) {
            self::markTestSkipped('needs intl');
        }
        self::assertSame('Mittwoch, 4.März', formatGmtTime('%A, %e.%B', self::TIME, 'de'));
        self::assertStringNotContainsString('Wednesday', formatGmtTime('%A', self::TIME, 'zh_CN'));
    }
}
