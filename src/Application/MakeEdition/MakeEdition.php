<?php

declare(strict_types=1);

namespace App\Application\MakeEdition;

use App\Application\MakeEdition\Component\CheckDue;
use App\Application\MakeEdition\Component\MakeAndKeep;
use App\Application\MakeEdition\Data\EditionTurn;
use App\Application\MakeEdition\Error\NothingDue;
use App\Domain\Edition\Edition;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the day's edition made and kept, once, when it is time. */
final readonly class MakeEdition
{
    /** @return Pipeline<EditionTurn, Edition, NothingDue|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EditionTurn::class, 'Make edition')->pipe(CheckDue::class)->pipe(MakeAndKeep::class);
    }
}
