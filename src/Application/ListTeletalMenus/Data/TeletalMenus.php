<?php

declare(strict_types=1);

namespace App\Application\ListTeletalMenus\Data;

use App\Domain\TeletalMenu;

/** The menus, by week. */
final readonly class TeletalMenus
{
    /** @param list<TeletalMenu> $menus */
    public function __construct(public array $menus)
    {
    }
}
