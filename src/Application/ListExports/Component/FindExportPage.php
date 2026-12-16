<?php

declare(strict_types=1);

namespace App\Application\ListExports\Component;

use App\Application\ListExports\Data\ExportsQuery;
use App\Application\ListExports\ReadModel\ExportPage;
use App\Application\ListExports\ReadModel\ListedExports;

/** The page asked for. The store can be down: that throws. */
final readonly class FindExportPage
{
    public function __construct(private ListedExports $exports)
    {
    }

    public function __invoke(ExportsQuery $query): ExportPage
    {
        return $this->exports->page($query->first, $query->after, $query->source);
    }
}
