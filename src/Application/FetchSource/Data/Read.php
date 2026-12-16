<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Data;

use App\Domain\FetchProblem;
use App\Domain\IncomingItems;
use App\Domain\Source;

/** A source read: what came, or why nothing did. */
final readonly class Read
{
    public function __construct(public Source $source, public IncomingItems|FetchProblem $outcome)
    {
    }
}
