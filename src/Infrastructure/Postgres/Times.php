<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use DateTimeImmutable;
use DateTimeZone;

/**
 * How times go into and come out of PostgreSQL: written in UTC with microseconds, read back as
 * text by to_char() (`Times::column()`), so no session time zone changes them.
 */
final readonly class Times
{
    private const string WRITE = 'Y-m-d H:i:s.uP';
    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    public static function write(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format(self::WRITE);
    }

    /** The column read as text, under its own name or the one given. */
    public static function column(string $name, ?string $as = null): string
    {
        return "to_char($name AT TIME ZONE 'UTC', " . self::TEXT . ') AS ' . ($as ?? $name);
    }

    public static function read(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }
}
