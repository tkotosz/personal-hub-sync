<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** Where notes are kept. It can be down, as a database can: that throws. */
interface Notes
{
    /**
     * Keeps a new note, with its id, and announces it (`sync.note.created`) in the same
     * transaction: both are saved, or neither.
     *
     * @throws RuntimeException the store is down
     */
    public function add(NoteText $text, DateTimeImmutable $at): Note;

    /**
     * Marks the note acknowledged, once: a note acknowledged already keeps its first time.
     *
     * @return bool whether it was acknowledged now (false: already, or no such note)
     * @throws RuntimeException the store is down
     */
    public function acknowledge(string $id, DateTimeImmutable $at): bool;
}
