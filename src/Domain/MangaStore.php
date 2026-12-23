<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Where the manga the owner is reading are kept. It can be down, as a database can: that throws. */
interface MangaStore
{
    /** the source that looks for their new chapters */
    public const string SOURCE_ID = '01a28000-0000-7000-8000-00000000000e';

    /**
     * @return list<Manga> by id
     * @throws RuntimeException the store is down
     */
    public function all(): array;

    /**
     * The list as MyAnimeList has it now, in place of the one before. What was found out about a manga stays; that of
     * one not on the list any more is forgotten.
     *
     * @param list<Manga> $reading
     * @throws RuntimeException the store is down
     */
    public function follow(array $reading): void;

    /**
     * Keeps what was found out about these; the ones not on the list any more are passed over.
     *
     * @param list<Manga> $manga
     * @throws RuntimeException the store is down
     */
    public function keep(array $manga): void;
}
