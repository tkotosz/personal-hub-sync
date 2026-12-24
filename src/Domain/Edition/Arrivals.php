<?php

declare(strict_types=1);

namespace App\Domain\Edition;

use DateTimeImmutable;
use RuntimeException;

/** What came from the sources, as an edition is made of it. The store can be down, as a database can: that throws. */
interface Arrivals
{
    /**
     * The articles first seen from the moment on and before the other, of the feeds that have a topic, oldest first.
     *
     * @return list<Article>
     * @throws RuntimeException the store is down
     */
    public function articles(DateTimeImmutable $from, DateTimeImmutable $until): array;

    /**
     * The new videos first seen in that time, oldest first.
     *
     * @return list<Video>
     * @throws RuntimeException the store is down
     */
    public function videos(DateTimeImmutable $from, DateTimeImmutable $until): array;

    /**
     * Articles first seen since then whose meaning is not known yet, by id with their text, oldest first.
     *
     * @return array<string, string>
     * @throws RuntimeException the store is down
     */
    public function withoutMeaning(DateTimeImmutable $since, int $most): array;

    /**
     * Keeps the meanings of articles, by the article's id. Those of articles gone since are passed over.
     *
     * @param array<string, Meaning> $meanings
     * @throws RuntimeException the store is down
     */
    public function giveMeaning(array $meanings): void;
}
