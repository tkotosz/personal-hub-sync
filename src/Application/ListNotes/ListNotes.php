<?php

declare(strict_types=1);

namespace App\Application\ListNotes;

use App\Application\ListNotes\Component\FindPage;
use App\Application\ListNotes\Data\NotesQuery;
use App\Application\ListNotes\ReadModel\NotePage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of notes, through its read model. */
final readonly class ListNotes
{
    /** @return Pipeline<NotesQuery, NotePage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NotesQuery::class, 'List notes')
            ->pipe(FindPage::class);
    }
}
