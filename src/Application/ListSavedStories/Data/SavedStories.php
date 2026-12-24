<?php

declare(strict_types=1);

namespace App\Application\ListSavedStories\Data;

use App\Domain\Edition\Story;

/** The stories saved to read later. */
final readonly class SavedStories
{
    /** @param list<Story> $stories the last saved first */
    public function __construct(public array $stories)
    {
    }
}
