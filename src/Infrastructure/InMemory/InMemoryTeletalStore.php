<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\TeletalDetails;
use App\Domain\TeletalMenu;
use App\Domain\TeletalStore;
use App\Domain\TeletalWeek;

/** Teletál's menus and details in memory, for the application tests. */
final class InMemoryTeletalStore implements TeletalStore
{
    /** @var array<string, TeletalMenu> by week */
    private array $menus = [];
    /** @var array<string, array<string, TeletalDetails>> by week, then day and code */
    private array $details = [];

    public function menus(): array
    {
        ksort($this->menus);

        return array_values($this->menus);
    }

    public function menu(TeletalWeek $week): ?TeletalMenu
    {
        return $this->menus[$week->asString()] ?? null;
    }

    public function keepMenu(TeletalMenu $menu): void
    {
        $this->menus[$menu->week->asString()] = $menu;
        unset($this->details[$menu->week->asString()]);
    }

    public function dropBefore(TeletalWeek $week): void
    {
        $stays = static fn (string $kept): bool => $kept >= $week->asString();
        $this->menus = array_filter($this->menus, $stays, ARRAY_FILTER_USE_KEY);
        $this->details = array_filter($this->details, $stays, ARRAY_FILTER_USE_KEY);
    }

    public function details(TeletalWeek $week, int $day, string $code): ?TeletalDetails
    {
        return $this->details[$week->asString()]["$day:$code"] ?? null;
    }

    public function keepDetails(TeletalWeek $week, int $day, string $code, TeletalDetails $details): void
    {
        $this->details[$week->asString()]["$day:$code"] = $details;
    }

    public function oneAtATime(callable $ask): mixed
    {
        return $ask();
    }
}
