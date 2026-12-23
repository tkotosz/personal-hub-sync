<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * Where Teletál's menus are kept, and the details asked for so far, until their week is over. It can be down, as a
 * database can: that throws.
 */
interface TeletalStore
{
    /**
     * Every menu kept, by week.
     *
     * @return list<TeletalMenu>
     * @throws RuntimeException the store is down
     */
    public function menus(): array;

    /** @throws RuntimeException the store is down */
    public function menu(TeletalWeek $week): ?TeletalMenu;

    /**
     * Keeps a menu in place of the week's last one, in the fetch's own transaction. The week's details go: another
     * dish may have a code now.
     *
     * @throws RuntimeException the store is down
     */
    public function keepMenu(TeletalMenu $menu): void;

    /**
     * Drops the menus and details of the weeks before this one.
     *
     * @throws RuntimeException the store is down
     */
    public function dropBefore(TeletalWeek $week): void;

    /** @throws RuntimeException the store is down */
    public function details(TeletalWeek $week, int $day, string $code): ?TeletalDetails;

    /** @throws RuntimeException the store is down */
    public function keepDetails(TeletalWeek $week, int $day, string $code, TeletalDetails $details): void;

    /**
     * Runs this alone: another call, from any request, waits until it is done. So Teletál is asked for one dish at a
     * time, whoever asks.
     *
     * @template T
     * @param callable(): T $ask
     * @return T
     * @throws RuntimeException the store is down
     */
    public function oneAtATime(callable $ask): mixed;
}
