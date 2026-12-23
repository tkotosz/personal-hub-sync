<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The trailers a movie had when they were last looked up, and which of those found now is a new one. */
final readonly class SeenTrailers
{
    private const string LOOKED_UP_EVERY = '-3 hours';
    /** one uploaded earlier is an old one that was listed late */
    private const string NEW_FOR = '-14 days';
    /** studios upload a trailer more than once within hours: for another country, for IMAX */
    private const int SAME_WITHIN_SECONDS = 86400;

    /**
     * @param list<Trailer> $trailers the first uploaded one first
     * @param ?DateTimeImmutable $at when they were looked up; null: never
     */
    public function __construct(public array $trailers = [], public ?DateTimeImmutable $at = null)
    {
    }

    public function areOld(DateTimeImmutable $now): bool
    {
        return $this->at === null || $this->at <= $now->modify(self::LOOKED_UP_EVERY);
    }

    /**
     * The trailer to tell of: the latest one that was not there before. None the first time, as a movie's trailers so
     * far are no news.
     *
     * @param list<Trailer> $found
     */
    public function newAmong(array $found, DateTimeImmutable $now): ?Trailer
    {
        if ($this->at === null) {
            return null;
        }
        $new = array_filter($found, fn (Trailer $trailer): bool => !$trailer->dub
            && $trailer->at > $now->modify(self::NEW_FOR)
            && !array_any($this->trailers, static fn (Trailer $seen): bool => $seen->video === $trailer->video
                || (!$seen->dub && self::isSameTime($seen->at, $trailer->at))));

        return self::sorted($new)[count($new) - 1] ?? null;
    }

    /** @param list<Trailer> $found */
    public function lookedUp(array $found, DateTimeImmutable $at): self
    {
        return new self(self::sorted($found), $at);
    }

    private static function isSameTime(DateTimeImmutable $one, DateTimeImmutable $other): bool
    {
        return abs($one->getTimestamp() - $other->getTimestamp()) <= self::SAME_WITHIN_SECONDS;
    }

    /**
     * @param array<Trailer> $trailers
     * @return list<Trailer>
     */
    private static function sorted(array $trailers): array
    {
        usort($trailers, static fn (Trailer $a, Trailer $b): int => $a->at <=> $b->at);

        return $trailers;
    }
}
