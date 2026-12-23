<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Teletal;
use App\Domain\TeletalMenu;
use App\Domain\TeletalStore;
use App\Domain\TeletalWeek;
use Psr\Clock\ClockInterface;

/**
 * Teletál's menus read: this week's and the next four, only those new or changed. The last good menu of a week stays
 * until a readable one comes; the weeks over are dropped. Each week with a menu is an item, so a new one is told once.
 * What is remembered, the files' versions, is with the menus.
 */
final readonly class ReadTeletal
{
    private const int WEEKS = 5;

    public function __construct(private Teletal $teletal, private TeletalStore $store, private ClockInterface $clock)
    {
    }

    public function __invoke(): IncomingItems
    {
        $weeks = TeletalWeek::from($this->clock->now(), self::WEEKS);
        $this->store->dropBefore($weeks[0]);
        $versions = [];
        foreach ($this->store->menus() as $menu) {
            $versions[$menu->week->asString()] = $menu->version;
        }
        $read = $this->teletal->menus($weeks, $versions);
        foreach ($read->menus as $menu) {
            $this->store->keepMenu($menu);
        }

        return new IncomingItems(
            // newest first, as every source lists its items
            array_reverse(array_map(self::item(...), $this->store->menus())),
            null,
            $read->problem,
        );
    }

    private static function item(TeletalMenu $menu): IncomingItem
    {
        $week = $menu->week->asString();

        return new IncomingItem(
            $week,
            "Teletál menu $week",
            "https://www.teletal.hu/etlap/{$menu->week->number}",
            null,
            ['week' => [$week], 'dishes' => [(string) count($menu->dishes)]],
        );
    }
}
