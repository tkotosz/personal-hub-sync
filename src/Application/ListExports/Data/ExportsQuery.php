<?php

declare(strict_types=1);

namespace App\Application\ListExports\Data;

/** The query: a page of exports, newest first, `first` of them after the cursor's; one source's when named. */
final readonly class ExportsQuery
{
    /** @param int<1, 100> $first */
    public function __construct(public int $first, public ?string $after = null, public ?string $source = null)
    {
    }
}
