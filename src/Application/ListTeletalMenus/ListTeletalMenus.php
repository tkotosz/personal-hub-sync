<?php

declare(strict_types=1);

namespace App\Application\ListTeletalMenus;

use App\Application\ListTeletalMenus\Component\FindTeletalMenus;
use App\Application\ListTeletalMenus\Data\TeletalMenus;
use App\Application\ListTeletalMenus\Data\TeletalMenusQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: Teletál's menus kept, this week's and the later ones. */
final readonly class ListTeletalMenus
{
    /** @return Pipeline<TeletalMenusQuery, TeletalMenus, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TeletalMenusQuery::class, 'Teletál menus')->pipe(FindTeletalMenus::class);
    }
}
