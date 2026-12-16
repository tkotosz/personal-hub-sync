<?php

declare(strict_types=1);

namespace App\Application\WriteNote\Component;

use App\Application\WriteNote\Data\NewNote;
use App\Domain\InvalidText;
use App\Domain\NoteText;
use Tkotosz\NoThrow\NoThrow;

/** The text checked: a note's text, or why it is not one. */
final readonly class CheckText
{
    #[NoThrow]
    public function __invoke(NewNote $note): NoteText|InvalidText
    {
        return NoteText::from($note->text);
    }
}
