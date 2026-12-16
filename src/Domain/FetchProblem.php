<?php

declare(strict_types=1);

namespace App\Domain;

/** Why a fetch failed (the site did not answer, the feed is gone, it is no feed), and what to do about it. */
final readonly class FetchProblem
{
    public function __construct(public string $message, public string $whatToDo)
    {
    }
}
