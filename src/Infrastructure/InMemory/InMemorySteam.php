<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Steam;

/** The owner's Steam games in memory: for the application tests, which set each game's minutes played (`game()`). */
final class InMemorySteam implements Steam
{
    /** @var array<int, array{string, int}> by app id: the name and the minutes played */
    private array $games = [];

    public function game(int $appId, string $name, int $minutes): void
    {
        $this->games[$appId] = [$name, $minutes];
    }

    public function ownedGames(): IncomingItems
    {
        $items = [];
        foreach ($this->games as $appId => [$name, $minutes]) {
            $items[] = new IncomingItem(
                "app:$appId@$minutes",
                $name,
                "https://store.steampowered.com/app/$appId",
                null,
                ['appId' => [(string) $appId], 'name' => [$name], 'playtimeMinutes' => [(string) $minutes]],
            );
        }

        return new IncomingItems($items);
    }
}
