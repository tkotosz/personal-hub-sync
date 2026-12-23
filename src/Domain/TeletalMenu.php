<?php

declare(strict_types=1);

namespace App\Domain;

/** What Teletál offers in a week, by day, and the version of the file it was read from (empty when none is given). */
final readonly class TeletalMenu
{
    /** @param list<TeletalDish> $dishes */
    public function __construct(public TeletalWeek $week, public string $version, public array $dishes)
    {
    }

    /** @return list<int> the days with something to order, the first one first */
    public function days(): array
    {
        $days = array_unique(array_map(static fn (TeletalDish $dish): int => $dish->day, $this->dishes));
        sort($days);

        return $days;
    }

    public function has(int $day, string $code): bool
    {
        return array_any(
            $this->dishes,
            static fn (TeletalDish $dish): bool => $dish->day === $day && $dish->code === $code,
        );
    }
}
