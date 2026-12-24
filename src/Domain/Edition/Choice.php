<?php

declare(strict_types=1);

namespace App\Domain\Edition;

/** What the owner did with a story. */
enum Choice: string
{
    case Passed = 'passed';
    /** to read later: it stays among the saved ones, whatever its edition, until it is read */
    case Saved = 'saved';
    case Read = 'read';
}
