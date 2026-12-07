<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Kemavo\SeoMatch\Support\DotNetDate;

final class DotNetDateTest extends TestCase
{
    /**
     * Values as System.Text.Json writes DateTime (Kind Utc / Unspecified / Local) and DateTimeOffset.
     */
    #[DataProvider('systemTextJsonDates')]
    public function testReadsSystemTextJsonDates(string $input, string $expectedUtc): void
    {
        $date = DotNetDate::parse($input);

        self::assertNotNull($date);
        self::assertSame('UTC', $date->getTimezone()->getName());
        self::assertSame($expectedUtc, $date->format('Y-m-d H:i:s.u'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function systemTextJsonDates(): iterable
    {
        yield 'utc, 7 fractional digits' => ['2026-12-07T09:30:00.1234567Z', '2026-12-07 09:30:00.123456'];
        yield 'utc, no fraction' => ['2026-12-07T09:30:00Z', '2026-12-07 09:30:00.000000'];
        yield 'unspecified kind' => ['2026-12-07T09:30:00', '2026-12-07 09:30:00.000000'];
        yield 'unspecified, short fraction' => ['2026-12-07T09:30:00.5', '2026-12-07 09:30:00.500000'];
        yield 'local kind with offset' => ['2026-12-07T10:30:00.25+01:00', '2026-12-07 09:30:00.250000'];
        yield 'negative offset' => ['2026-12-07T04:30:00-05:00', '2026-12-07 09:30:00.000000'];
        yield 'max value' => ['9999-12-31T23:59:59.9999999', '9999-12-31 23:59:59.999999'];
    }

    public function testUnspecifiedKindUsesTheAssumedTimeZone(): void
    {
        $date = DotNetDate::parse('2026-12-07T10:30:00', new \DateTimeZone('Europe/Warsaw'));

        self::assertNotNull($date);
        self::assertSame('2026-12-07 09:30:00', $date->format('Y-m-d H:i:s'));
    }

    public function testMinValueMeansNotSet(): void
    {
        self::assertNull(DotNetDate::parse('0001-01-01T00:00:00'));
    }

    #[DataProvider('invalidDates')]
    public function testRejectsInvalidDates(string $input): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DotNetDate::parse($input);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDates(): iterable
    {
        yield 'empty' => [''];
        yield 'words' => ['tomorrow'];
        yield 'no such month' => ['2026-13-01T00:00:00'];
        yield 'no such day' => ['2026-02-30T00:00:00'];
        yield 'hour 24' => ['2026-12-07T24:00:00'];
        yield 'too many fraction digits' => ['2026-12-07T09:30:00.12345678Z'];
    }

    public function testFormatsInUtcWithMilliseconds(): void
    {
        $date = new \DateTimeImmutable('2026-12-07 10:30:00.123456', new \DateTimeZone('Europe/Warsaw'));

        self::assertSame('2026-12-07T09:30:00.123Z', DotNetDate::format($date));
        self::assertNull(DotNetDate::format(null));
    }
}
