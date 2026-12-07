<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Support;

/**
 * Dates as System.Text.Json writes .NET DateTime / DateTimeOffset values, e.g.
 * "2026-12-07T09:30:00", "2026-12-07T09:30:00.1234567Z" or "2026-12-07T10:30:00.5+01:00".
 */
final class DotNetDate
{
    private const PATTERN = '/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2})(?:[.,](\d{1,7}))?)?)?\s*(Z|[+-]\d{2}:?\d{2})?$/i';

    /**
     * Parses such a date and returns it in UTC.
     *
     * A value without an offset (DateTimeKind.Unspecified) is read in $assume (UTC when null).
     * Returns null for DateTime.MinValue ("0001-01-01T00:00:00"), which .NET uses for "not set".
     *
     * @throws \InvalidArgumentException when the value is not such a date
     */
    public static function parse(string $value, ?\DateTimeZone $assume = null): ?\DateTimeImmutable
    {
        if (preg_match(self::PATTERN, trim($value), $match) !== 1) {
            throw new \InvalidArgumentException('Expected an ISO-8601 date such as "2026-12-07T09:30:00Z".');
        }

        $year = (int) $match[1];
        $month = (int) $match[2];
        $day = (int) $match[3];
        if ($year <= 1) {
            return null;
        }
        if (!checkdate($month, $day, $year)) {
            throw new \InvalidArgumentException('The date does not exist.');
        }

        $hour = (int) ($match[4] ?? 0);
        $minute = (int) ($match[5] ?? 0);
        $second = (int) ($match[6] ?? 0);
        if ($hour > 23 || $minute > 59 || $second > 59) {
            throw new \InvalidArgumentException('The time is out of range.');
        }

        $fraction = substr(str_pad($match[7] ?? '', 6, '0'), 0, 6);
        $offset = strtoupper($match[8] ?? '');

        $utc = new \DateTimeZone('UTC');
        if ($offset === '') {
            $zone = $assume ?? $utc;
        } elseif ($offset === 'Z') {
            $zone = $utc;
        } else {
            $zone = new \DateTimeZone($offset);
        }

        $text = sprintf('%04d-%02d-%02d %02d:%02d:%02d.%s', $year, $month, $day, $hour, $minute, $second, $fraction);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $text, $zone);
        if ($date === false) {
            throw new \InvalidArgumentException('The date could not be read.');
        }

        return $date->setTimezone($utc);
    }

    /**
     * ISO-8601 in UTC with milliseconds, e.g. "2026-12-07T09:30:00.123Z".
     */
    public static function format(?\DateTimeImmutable $date): ?string
    {
        if ($date === null) {
            return null;
        }

        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
