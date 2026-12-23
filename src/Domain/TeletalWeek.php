<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

use function Safe\preg_match;

/** An ISO week, as Teletál publishes its menus: `2027-W01`. */
final readonly class TeletalWeek
{
    public function __construct(public int $year, public int $number)
    {
    }

    /** The week of a text such as `2027-W01`; null when it is none. */
    public static function parse(string $week): ?self
    {
        return preg_match('/^(20\d{2})-W(0[1-9]|[1-4]\d|5[0-3])$/D', $week, $parts) === 1
            ? new self((int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0))
            : null;
    }

    /**
     * This many weeks from the one of a moment on, as it is in Budapest.
     *
     * @return list<self>
     */
    public static function from(DateTimeImmutable $moment, int $count): array
    {
        $here = $moment->setTimezone(new DateTimeZone('Europe/Budapest'));
        $weeks = [];
        for ($ahead = 0; $ahead < $count; ++$ahead) {
            $day = $here->modify("+$ahead weeks");
            $weeks[] = new self((int) $day->format('o'), (int) $day->format('W'));
        }

        return $weeks;
    }

    /** @return non-empty-string */
    public function asString(): string
    {
        return sprintf('%d-W%02d', $this->year, $this->number);
    }
}
