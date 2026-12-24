<?php

declare(strict_types=1);

namespace App\Infrastructure\YouTube;

use RuntimeException;

/** YouTube refuses its public feeds for a while (429 or 503). The Data API is another door, with limits of its own. */
final class FeedLimited extends RuntimeException
{
    public function __construct(public readonly int $retry)
    {
        parent::__construct('YouTube refuses its feeds for now');
    }
}
