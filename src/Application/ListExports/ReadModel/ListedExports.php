<?php

declare(strict_types=1);

namespace App\Application\ListExports\ReadModel;

use RuntimeException;

/** The exports as a list reads them. It can be down: that throws. */
interface ListedExports
{
    /**
     * Up to `$first` exports, newest first, after the export with the id given (from the start
     * when null); one source's when named.
     *
     * @param int<1, 100> $first
     * @throws RuntimeException the store is down
     */
    public function page(int $first, ?string $afterId, ?string $source): ExportPage;
}
