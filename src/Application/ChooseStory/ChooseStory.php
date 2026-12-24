<?php

declare(strict_types=1);

namespace App\Application\ChooseStory;

use App\Application\ChooseStory\Component\KeepChoice;
use App\Application\ChooseStory\Data\StoryChoice;
use App\Application\ChooseStory\Error\StoryNotFound;
use App\Domain\Edition\Story;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner passes a story, saves it for later, has read it, or takes that back. */
final readonly class ChooseStory
{
    /** @return Pipeline<StoryChoice, Story, StoryNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(StoryChoice::class, 'Choose story')->pipe(KeepChoice::class);
    }
}
