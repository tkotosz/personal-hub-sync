<?php

declare(strict_types=1);

namespace App\Application\ShowEdition;

use App\Application\ShowEdition\Component\FindEdition;
use App\Application\ShowEdition\Data\EditionQuery;
use App\Application\ShowEdition\Error\EditionNotFound;
use App\Domain\Edition\KeptEdition;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the edition of a day, or the latest. */
final readonly class ShowEdition
{
    /** @return Pipeline<EditionQuery, KeptEdition, EditionNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EditionQuery::class, 'Show edition')->pipe(FindEdition::class);
    }
}
