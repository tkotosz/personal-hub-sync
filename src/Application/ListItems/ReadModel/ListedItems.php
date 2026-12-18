<?php

declare(strict_types=1);

namespace App\Application\ListItems\ReadModel;

use App\Domain\Item;
use DateTimeImmutable;
use RuntimeException;

/** The items as a list reads them. It can be down: that throws. */
interface ListedItems
{
    /**
     * Up to `$first` items, newest first, after the item with the id given (from the start when
     * null); one source's when named, those first seen at or after `$since` when given. A source
     * name nothing has gives an empty page.
     *
     * @param int<1, 100> $first
     * @throws RuntimeException the store is down
     */
    public function page(
        int $first,
        ?string $afterId,
        ?string $source,
        ?DateTimeImmutable $since,
        ?DateTimeImmutable $publishedSince = null,
        ?string $channel = null,
    ): ItemPage;

    /** @throws RuntimeException the store is down */
    public function item(string $id): ?Item;
}
