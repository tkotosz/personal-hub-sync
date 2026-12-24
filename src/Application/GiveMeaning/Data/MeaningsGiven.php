<?php

declare(strict_types=1);

namespace App\Application\GiveMeaning\Data;

use App\Domain\Edition\MeaningState;

/** What a turn did: how many articles got their meaning, and how far they are now. */
final readonly class MeaningsGiven
{
    public function __construct(public int $given, public MeaningState $state)
    {
    }
}
