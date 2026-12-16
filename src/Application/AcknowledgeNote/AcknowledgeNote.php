<?php

declare(strict_types=1);

namespace App\Application\AcknowledgeNote;

use App\Application\AcknowledgeNote\Component\MarkAcknowledged;
use App\Application\AcknowledgeNote\Data\Acknowledged;
use App\Application\AcknowledgeNote\Data\NoteCreated;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case behind the event consumer: a note's "created" event received, the note marked
 * acknowledged. A repeat of the event changes nothing.
 */
final readonly class AcknowledgeNote
{
    /** @return Pipeline<NoteCreated, Acknowledged, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoteCreated::class, 'Acknowledge note')
            ->pipe(MarkAcknowledged::class);
    }
}
