<?php

declare(strict_types=1);

namespace App\Application\ChooseStory\Component;

use App\Application\ChooseStory\Data\StoryChoice;
use App\Application\ChooseStory\Error\StoryNotFound;
use App\Domain\Edition\Editions;
use App\Domain\Edition\Story;
use Psr\Clock\ClockInterface;

/** The choice kept. The store can be down: that throws. */
final readonly class KeepChoice
{
    public function __construct(private Editions $editions, private ClockInterface $clock)
    {
    }

    public function __invoke(StoryChoice $choice): Story|StoryNotFound
    {
        return $this->editions->choose($choice->storyId, $choice->choice, $this->clock->now())
            ?? new StoryNotFound($choice->storyId);
    }
}
