<?php

declare(strict_types=1);

namespace App\Application\ListNotes\ReadModel;

use RuntimeException;

/** The notes as a list reads them. It can be down: that throws. */
interface ListedNotes
{
    /**
     * Up to `$first` notes, newest first, after the note with the id given (from its start when
     * null).
     *
     * @param int<1, 100> $first
     * @throws RuntimeException the store is down
     */
    public function page(int $first, ?string $afterId): NotePage;
}
