<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Teletál, a Hungarian meal delivery: the menu of each week, published as a spreadsheet, and its page for one dish.
 * Whatever goes wrong is a problem returned, not thrown.
 */
interface Teletal
{
    public const string SOURCE_ID = '01a28000-0000-7000-8000-00000000000d';

    /**
     * The menus of these weeks that have another version than the known one. An unchanged one is not downloaded again,
     * and a week not published yet is just left out. One that can't be read keeps no other from being read.
     *
     * @param list<TeletalWeek> $weeks
     * @param array<string, string> $versions the known versions, by week
     */
    public function menus(array $weeks, array $versions): ReadMenus;

    /** The details of a dish on a week's menu. It takes Teletál seconds: ask only for a dish somebody looks at. */
    public function details(TeletalWeek $week, int $day, string $code): TeletalDetails|FetchProblem;
}
