<?php

declare(strict_types=1);

namespace App\Application\ListExports\ReadModel;

use App\Domain\Export;

/** A page of exports, newest first: the exports, whether more follow, and how many match in all. */
final readonly class ExportPage
{
    /** @param list<Export> $exports */
    public function __construct(public array $exports, public bool $hasNextPage, public int $totalCount)
    {
    }
}
