<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * What the hub is told of a source's fetching: that it started to fail, and that it works again; once
 * each a failing streak. It can be down, as a database can: that throws.
 */
interface Announcements
{
    /** @throws RuntimeException the store is down */
    public function failed(Source $source, Problem $problem): void;

    /** @throws RuntimeException the store is down */
    public function recovered(Source $source): void;
}
