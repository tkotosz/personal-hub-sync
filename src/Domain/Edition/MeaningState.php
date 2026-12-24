<?php

declare(strict_types=1);

namespace App\Domain\Edition;

/** How far the articles' meanings are. */
enum MeaningState: string
{
    /** every article has one */
    case Complete = 'complete';
    /** more are to come, a few at a time */
    case Coming = 'coming';
    /** the embedder did not answer */
    case NoAnswer = 'no answer';
}
