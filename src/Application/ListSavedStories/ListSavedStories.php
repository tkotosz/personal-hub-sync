<?php

declare(strict_types=1);

namespace App\Application\ListSavedStories;

use App\Application\ListSavedStories\Component\FindSaved;
use App\Application\ListSavedStories\Data\SavedQuery;
use App\Application\ListSavedStories\Data\SavedStories;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the stories saved to read later, of every edition. */
final readonly class ListSavedStories
{
    /** @return Pipeline<SavedQuery, SavedStories, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SavedQuery::class, 'Saved stories')->pipe(FindSaved::class);
    }
}
