<?php

declare(strict_types=1);

namespace App\Application\ListSavedStories\Component;

use App\Application\ListSavedStories\Data\SavedQuery;
use App\Application\ListSavedStories\Data\SavedStories;
use App\Domain\Edition\Editions;

/** The saved ones found. The store can be down: that throws. */
final readonly class FindSaved
{
    public function __construct(private Editions $editions)
    {
    }

    public function __invoke(SavedQuery $query): SavedStories
    {
        return new SavedStories($this->editions->saved());
    }
}
