<?php

declare(strict_types=1);

namespace App\Application\ListTeletalMenus\Data;

/** The menus of these weeks: of one (`2027-W01`), or of every week not over yet. */
final readonly class TeletalMenusQuery
{
    public function __construct(public ?string $week = null)
    {
    }
}
