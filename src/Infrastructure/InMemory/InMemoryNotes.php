<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListNotes\ReadModel\ListedNotes;
use App\Application\ListNotes\ReadModel\NotePage;
use App\Domain\Note;
use App\Domain\Notes;
use App\Domain\NoteText;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;

/** The notes in memory: for the application tests. The events a real store announces are only listed (`announced`). */
final class InMemoryNotes implements Notes, ListedNotes
{
    /** @var array<string, Note> by id, oldest first */
    private array $notes = [];

    /** @var list<string> the event types the real store would have recorded, with the note's id */
    public array $announced = [];

    public function add(NoteText $text, DateTimeImmutable $at): Note
    {
        $note = new Note(Uuid7::at($at), $text, $at);
        $this->notes[$note->id] = $note;
        $this->announced[] = "sync.note.created $note->id";

        return $note;
    }

    public function acknowledge(string $id, DateTimeImmutable $at): bool
    {
        $note = $this->notes[$id] ?? null;
        if ($note === null || $note->acknowledgedAt !== null) {
            return false;
        }
        $this->notes[$id] = new Note($note->id, $note->text, $note->createdAt, $at);

        return true;
    }

    public function page(int $first, ?string $afterId): NotePage
    {
        $newestFirst = array_reverse(array_values($this->notes));
        if ($afterId !== null) {
            $newestFirst = array_values(array_filter(
                $newestFirst,
                static fn (Note $n): bool => strcmp($n->id, $afterId) < 0,
            ));
        }

        return new NotePage(array_slice($newestFirst, 0, $first), count($newestFirst) > $first, count($this->notes));
    }
}
