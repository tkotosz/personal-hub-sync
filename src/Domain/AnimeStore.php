<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * Where the anime are kept: those on the owner's list and those of the seasons around now, and the names they are
 * uploaded under. It can be down, as a database can: that throws.
 */
interface AnimeStore
{
    /** the source that finds the owner's anime among the uploads */
    public const string SOURCE_ID = '01a28000-0000-7000-8000-00000000000b';

    /**
     * @return list<Anime> by id
     * @throws RuntimeException the store is down
     */
    public function all(): array;

    /**
     * Keeps these anime in place of all others.
     *
     * @param list<Anime> $anime
     * @throws RuntimeException the store is down
     */
    public function replace(array $anime): void;

    /**
     * @return list<ReleaseName> by name
     * @throws RuntimeException the store is down
     */
    public function names(): array;

    /**
     * Keeps the names seen, each with the anime it was found to be; one the owner chose stays as chosen. Names not
     * seen since `$forgetBefore` are forgotten, unless chosen.
     *
     * @param list<ReleaseName> $names
     * @throws RuntimeException the store is down
     */
    public function see(array $names, DateTimeImmutable $forgetBefore): void;

    /**
     * The owner says that this name is that anime; another name chosen for it before is not any more.
     *
     * @throws RuntimeException the store is down
     */
    public function choose(string $name, int $animeId, DateTimeImmutable $at): void;
}
