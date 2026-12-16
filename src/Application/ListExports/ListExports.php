<?php

declare(strict_types=1);

namespace App\Application\ListExports;

use App\Application\ListExports\Component\FindExportPage;
use App\Application\ListExports\Data\ExportsQuery;
use App\Application\ListExports\ReadModel\ExportPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of the exports kept, newest first. */
final readonly class ListExports
{
    /** @return Pipeline<ExportsQuery, ExportPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ExportsQuery::class, 'List exports')
            ->pipe(FindExportPage::class);
    }
}
