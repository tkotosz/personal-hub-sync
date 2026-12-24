<?php

declare(strict_types=1);

namespace App\Application\ChooseStory\Data;

use App\Domain\Edition\Choice;

/** The command: what the owner did with a story; null takes back what was done before. */
final readonly class StoryChoice
{
    public function __construct(public string $storyId, public ?Choice $choice)
    {
    }
}
