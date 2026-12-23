<?php

declare(strict_types=1);

namespace App\Domain;

/** The menus that are new or changed at Teletál, and what went wrong with the others, if anything. */
final readonly class ReadMenus
{
    /** @param list<TeletalMenu> $menus */
    public function __construct(public array $menus, public ?FetchProblem $problem = null)
    {
    }
}
