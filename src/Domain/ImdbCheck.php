<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * What IMDb's change check saw: the watchlist's id and when it last changed, how many ratings
 * there are, and a digest of the newest ratings (title, score, date). Compared with what the last
 * fetch saw (the source's `state`), it says what to export; nothing of the owner's titles is kept,
 * only the digest.
 */
final readonly class ImdbCheck
{
    /** a ratings export at least this often, whatever the check says (a score changed on an older title) */
    public const int FULL_EXPORT_EVERY = 7 * 86400;

    /**
     * @param non-empty-string $watchlistId
     * @param non-empty-string $ratingsDigest
     */
    public function __construct(
        public string $watchlistId,
        public string $watchlistModifiedAt,
        public int $ratingsTotal,
        public string $ratingsDigest,
    ) {
    }

    /**
     * What to export now, given what the last fetch remembered: the ratings when their count or
     * the newest ones changed, or a week has passed since the last ratings export (or there was
     * none); the watchlist when it changed (or was never exported).
     *
     * @param array<string, string|int> $state
     * @return list<ImdbList>
     */
    public function toExport(array $state, DateTimeImmutable $now): array
    {
        $exportedAt = $state['ratingsExportedAt'] ?? null;
        $ratings = ($state['ratingsTotal'] ?? null) !== $this->ratingsTotal
            || ($state['ratingsDigest'] ?? null) !== $this->ratingsDigest
            || !is_int($exportedAt)
            || $now->getTimestamp() - $exportedAt >= self::FULL_EXPORT_EVERY;
        $watchlist = ($state['watchlistModifiedAt'] ?? null) !== $this->watchlistModifiedAt;

        return array_values(array_filter([
            $ratings ? ImdbList::Ratings : null,
            $watchlist ? ImdbList::Watchlist : null,
        ]));
    }

    /**
     * What to remember after the exports were made: this check, and when the ratings were last
     * exported.
     *
     * @param array<string, string|int> $state
     * @param list<ImdbList> $exported
     * @return array<string, string|int>
     */
    public function remembered(array $state, array $exported, DateTimeImmutable $now): array
    {
        $exportedAt = $state['ratingsExportedAt'] ?? null;

        return [
            'watchlistModifiedAt' => $this->watchlistModifiedAt,
            'ratingsTotal' => $this->ratingsTotal,
            'ratingsDigest' => $this->ratingsDigest,
            'ratingsExportedAt' => in_array(ImdbList::Ratings, $exported, true)
                ? $now->getTimestamp()
                : (is_int($exportedAt) ? $exportedAt : 0),
        ];
    }
}
