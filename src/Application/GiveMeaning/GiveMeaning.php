<?php

declare(strict_types=1);

namespace App\Application\GiveMeaning;

use App\Application\GiveMeaning\Component\EmbedWaiting;
use App\Application\GiveMeaning\Data\MeaningsGiven;
use App\Application\GiveMeaning\Data\MeaningTurn;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the next articles get their meaning, a few a turn, so that an edition can be made of them at once. */
final readonly class GiveMeaning
{
    /** @return Pipeline<MeaningTurn, MeaningsGiven, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MeaningTurn::class, 'Give meaning')->pipe(EmbedWaiting::class);
    }
}
