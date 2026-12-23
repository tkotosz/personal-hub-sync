<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\FetchProblem;
use App\Domain\ReadMenus;
use App\Domain\Teletal;
use App\Domain\TeletalDetails;
use App\Domain\TeletalMenu;
use App\Domain\TeletalWeek;

/** Teletál in memory, for the application tests: the menus published, what is wrong there, and what it was asked for. */
final class InMemoryTeletal implements Teletal
{
    /** @var array<string, TeletalMenu> by week */
    public array $published = [];
    public ?FetchProblem $problem = null;
    /** @var list<string> the dishes asked for: `2027-W01 1:Q` */
    public array $asked = [];

    public function menus(array $weeks, array $versions): ReadMenus
    {
        $menus = [];
        foreach ($weeks as $week) {
            $menu = $this->published[$week->asString()] ?? null;
            if ($menu !== null && $menu->version !== ($versions[$week->asString()] ?? null)) {
                $menus[] = $menu;
            }
        }

        return new ReadMenus($this->problem === null ? $menus : [], $this->problem);
    }

    public function details(TeletalWeek $week, int $day, string $code): TeletalDetails|FetchProblem
    {
        $this->asked[] = "{$week->asString()} $day:$code";

        return $this->problem ?? new TeletalDetails([]);
    }
}
