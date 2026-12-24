<?php

declare(strict_types=1);

namespace App\Application\MakeEdition\Data;

use App\Domain\Edition\MeaningState;

/** The command: make the day's edition if it is time, with the articles' meanings this far. */
final readonly class EditionTurn
{
    public function __construct(public MeaningState $meanings)
    {
    }
}
