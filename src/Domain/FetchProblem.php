<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Why a fetch failed (the site did not answer, the feed is gone, it is no feed, the login was
 * refused), what to do about it, and whether only the owner can fix it (a login to renew): then
 * the owner is told at once, not after a day of failing.
 */
final readonly class FetchProblem
{
    public function __construct(public string $message, public string $whatToDo, public bool $ownerMustAct = false)
    {
    }
}
