<?php

declare(strict_types=1);

namespace App\Domain\Edition;

use DateTimeImmutable;
use RuntimeException;

/** Where the editions are kept, for good. It can be down, as a database can: that throws. */
interface Editions
{
    /** @throws RuntimeException the store is down */
    public function has(string $day): bool;

    /**
     * Keeps a new edition, and has the owner told that it is out when `$tell`, both or neither. One already kept for
     * the day stays as it is, and nothing is told.
     *
     * @throws RuntimeException the store is down
     */
    public function keep(Edition $edition, bool $tell): void;

    /**
     * The edition of the day, or the latest when none is given.
     *
     * @throws RuntimeException the store is down
     */
    public function find(?string $day): ?KeptEdition;

    /**
     * The days that have an edition, the latest first.
     *
     * @return list<string>
     * @throws RuntimeException the store is down
     */
    public function days(int $most): array;

    /**
     * The stories saved to read later, of every edition, the last saved first.
     *
     * @return list<Story>
     * @throws RuntimeException the store is down
     */
    public function saved(): array;

    /**
     * Keeps what the owner did with a story, or that it was taken back (null).
     *
     * @return Story|null the story now; null when there is no such story
     * @throws RuntimeException the store is down
     */
    public function choose(string $storyId, ?Choice $choice, DateTimeImmutable $at): ?Story;
}
