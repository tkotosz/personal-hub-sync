<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Telling the owner a source keeps failing: a push through the notifier. It can be down, as a database can: that throws. */
interface Notices
{
    /** @throws RuntimeException the store is down */
    public function tell(Source $source, Problem $problem): void;
}
