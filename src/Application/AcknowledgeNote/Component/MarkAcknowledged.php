<?php

declare(strict_types=1);

namespace App\Application\AcknowledgeNote\Component;

use App\Application\AcknowledgeNote\Data\Acknowledged;
use App\Application\AcknowledgeNote\Data\NoteCreated;
use App\Domain\Notes;

/** The note marked acknowledged, once. The store can be down: that throws. */
final readonly class MarkAcknowledged
{
    public function __construct(private Notes $notes)
    {
    }

    public function __invoke(NoteCreated $created): Acknowledged
    {
        return new Acknowledged($created->noteId, $this->notes->acknowledge($created->noteId, $created->receivedAt));
    }
}
