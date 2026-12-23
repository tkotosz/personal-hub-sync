<?php

declare(strict_types=1);

namespace App\Application\ListTeletalMenus\Component;

use App\Application\ListTeletalMenus\Data\TeletalMenus;
use App\Application\ListTeletalMenus\Data\TeletalMenusQuery;
use App\Domain\TeletalMenu;
use App\Domain\TeletalStore;
use App\Domain\TeletalWeek;
use Psr\Clock\ClockInterface;

/** A week over is left out, also when no fetch has dropped it yet. The store can be down: that throws. */
final readonly class FindTeletalMenus
{
    public function __construct(private TeletalStore $store, private ClockInterface $clock)
    {
    }

    public function __invoke(TeletalMenusQuery $query): TeletalMenus
    {
        $now = TeletalWeek::from($this->clock->now(), 1)[0]->asString();

        return new TeletalMenus(array_values(array_filter(
            $this->store->menus(),
            static fn (TeletalMenu $menu): bool => $menu->week->asString() >= $now
                && ($query->week === null || $menu->week->asString() === $query->week),
        )));
    }
}
