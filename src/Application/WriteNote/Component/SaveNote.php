<?php

declare(strict_types=1);

namespace App\Application\WriteNote\Component;

use App\Domain\Note;
use App\Domain\Notes;
use App\Domain\NoteText;
use Psr\Clock\ClockInterface;

/** The note kept (and announced), written now. The store can be down: that throws. */
final readonly class SaveNote
{
    public function __construct(private Notes $notes, private ClockInterface $clock)
    {
    }

    public function __invoke(NoteText $text): Note
    {
        return $this->notes->add($text, $this->clock->now());
    }
}
