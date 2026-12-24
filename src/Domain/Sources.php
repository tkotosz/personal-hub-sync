<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Edition\Topic;
use DateTimeImmutable;
use RuntimeException;

/** Where sources are kept. It can be down, as a database can: that throws. */
interface Sources
{
    /**
     * Keeps a new feed source, with its id: on, not announcing yet, never fetched.
     *
     * @throws RuntimeException the store is down
     */
    public function addFeed(
        SourceName $name,
        FeedUrl $url,
        ItemLink $itemLink,
        FetchInterval $interval,
        KeepCount $keep,
        DateTimeImmutable $at,
        Topic $topic = Topic::None,
    ): Source;

    /** @throws RuntimeException the store is down */
    public function find(string $id): ?Source;

    /** @throws RuntimeException the store is down */
    public function named(SourceName $name): ?Source;

    /**
     * Every source, oldest first.
     *
     * @return list<Source>
     * @throws RuntimeException the store is down
     */
    public function all(): array;

    /**
     * Saves a source's settings and status as they are now.
     *
     * @throws RuntimeException the store is down
     */
    public function save(Source $source): void;

    /**
     * Removes a source and every item kept from it.
     *
     * @throws RuntimeException the store is down
     */
    public function delete(Source $source): void;
}
