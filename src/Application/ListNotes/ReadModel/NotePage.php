<?php

declare(strict_types=1);

namespace App\Application\ListNotes\ReadModel;

use App\Domain\Note;

/** A page of notes, newest first: the notes, whether more follow, and how many there are in all. */
final readonly class NotePage
{
    /** @param list<Note> $notes */
    public function __construct(public array $notes, public bool $hasNextPage, public int $totalCount)
    {
    }
}
