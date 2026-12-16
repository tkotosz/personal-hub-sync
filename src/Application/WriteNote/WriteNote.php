<?php

declare(strict_types=1);

namespace App\Application\WriteNote;

use App\Application\WriteNote\Component\CheckText;
use App\Application\WriteNote\Component\SaveNote;
use App\Application\WriteNote\Data\NewNote;
use App\Domain\InvalidText;
use App\Domain\Note;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a note's text checked, the note kept and announced. */
final readonly class WriteNote
{
    /** @return Pipeline<NewNote, Note, InvalidText|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewNote::class, 'Write note')
            ->pipe(CheckText::class)
            ->pipe(SaveNote::class);
    }
}
