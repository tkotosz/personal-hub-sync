<?php

declare(strict_types=1);

namespace App\Application\ListSources\ReadModel;

use RuntimeException;

/** The sources as a list reads them. It can be down: that throws. */
interface ListedSources
{
    /**
     * Up to `$first` sources, oldest first, after the source with the id given (from the start when null).
     *
     * @param int<1, 100> $first
     * @throws RuntimeException the store is down
     */
    public function page(int $first, ?string $afterId): SourcePage;

    /** @throws RuntimeException the store is down */
    public function source(string $id): ?ListedSource;
}
