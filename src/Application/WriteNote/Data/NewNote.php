<?php

declare(strict_types=1);

namespace App\Application\WriteNote\Data;

/** The command: a note to write, its text as typed. */
final readonly class NewNote
{
    public function __construct(public string $text)
    {
    }
}
