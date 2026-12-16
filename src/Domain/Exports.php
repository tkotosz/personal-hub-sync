<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** Where the exports brought in are recorded. It can be down, as a database can: that throws. */
interface Exports
{
    /**
     * Records an export written to files and, when the source is announcing, announces it
     * (`sync.export.received`) in the same transaction; then only the newest `keep` exports of the
     * source stay recorded (their files are not touched: a rule usually moved them on).
     *
     * @throws RuntimeException the store is down
     */
    public function keep(Source $source, IncomingExport $export, SavedFile $file, DateTimeImmutable $at): Export;
}
