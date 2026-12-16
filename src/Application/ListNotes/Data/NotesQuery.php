<?php

declare(strict_types=1);

namespace App\Application\ListNotes\Data;

/** The query: a page of notes, newest first, `first` of them after the cursor. */
final readonly class NotesQuery
{
    /** @param int<1, 100> $first */
    public function __construct(public int $first, public ?string $after = null)
    {
    }
}
