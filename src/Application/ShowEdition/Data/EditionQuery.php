<?php

declare(strict_types=1);

namespace App\Application\ShowEdition\Data;

/** Asks for the edition of a day (YYYY-MM-DD), or the latest when none is given. */
final readonly class EditionQuery
{
    public function __construct(public ?string $day)
    {
    }
}
