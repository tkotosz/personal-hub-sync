<?php

declare(strict_types=1);

namespace App\Application\AcknowledgeNote\Data;

/** The result: whether the note was acknowledged now, or had been already (or is gone). */
final readonly class Acknowledged
{
    public function __construct(public string $noteId, public bool $now)
    {
    }
}
