<?php

declare(strict_types=1);

namespace App\Application\ListNotes\Component;

use App\Application\ListNotes\Data\NotesQuery;
use App\Application\ListNotes\ReadModel\ListedNotes;
use App\Application\ListNotes\ReadModel\NotePage;

/** The page asked for. The store can be down: that throws. */
final readonly class FindPage
{
    public function __construct(private ListedNotes $notes)
    {
    }

    public function __invoke(NotesQuery $query): NotePage
    {
        return $this->notes->page($query->first, $query->after);
    }
}
