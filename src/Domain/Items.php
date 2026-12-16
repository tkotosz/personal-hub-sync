<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** Where the items brought in are kept. It can be down, as a database can: that throws. */
interface Items
{
    /**
     * Keeps the items not seen from this source before (by the source's id for them), and when the
     * source is announcing, announces each (`sync.item.received`) in the same transaction. They are
     * first seen a millisecond apart, the oldest first, so a list newest first keeps the source's
     * order. Then only the newest `keep` items of the source stay, and every item the source still
     * lists: one dropped while still listed would come back as new, and be announced again.
     *
     * @return list<Item> the new ones, oldest first
     * @throws RuntimeException the store is down
     */
    public function keepNew(Source $source, IncomingItems $incoming, DateTimeImmutable $at): array;
}
