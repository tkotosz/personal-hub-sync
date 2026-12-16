<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\ImdbCheck;
use App\Domain\ImdbList;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** A unit test of the change check's decision at its edges: what the feature does not spell out. */
final class ImdbCheckTest extends TestCase
{
    private const string NOW = '2026-12-16T09:00:00Z';

    public function testNothingRememberedExportsBoth(): void
    {
        self::assertSame([ImdbList::Ratings, ImdbList::Watchlist], self::check()->toExport([], self::now()));
    }

    public function testWhatItRemembersExportsNothingWithinAWeek(): void
    {
        $check = self::check();
        $state = $check->remembered([], [ImdbList::Ratings, ImdbList::Watchlist], self::now());

        self::assertSame([], $check->toExport($state, self::now()->modify('+6 days 23 hours')));
        self::assertSame([ImdbList::Ratings], $check->toExport($state, self::now()->modify('+7 days')));
    }

    public function testACountOrADigestThatDiffersExportsTheRatings(): void
    {
        $state = self::check()->remembered([], [ImdbList::Ratings, ImdbList::Watchlist], self::now());

        self::assertSame([ImdbList::Ratings], self::check(total: 1451)->toExport($state, self::now()));
        self::assertSame([ImdbList::Ratings], self::check(digest: 'other')->toExport($state, self::now()));
        self::assertSame(
            [ImdbList::Watchlist],
            self::check(watchlist: '2026-12-02T00:00:00Z')->toExport($state, self::now()),
        );
    }

    public function testTheRatingsExportTimeIsKeptWhenOnlyTheWatchlistIsExported(): void
    {
        $check = self::check();
        $state = $check->remembered([], [ImdbList::Ratings], self::now());
        $later = $check->remembered($state, [ImdbList::Watchlist], self::now()->modify('+1 day'));

        self::assertSame(self::now()->getTimestamp(), $later['ratingsExportedAt']);
        self::assertSame([
            'watchlistModifiedAt' => '2026-12-01T10:00:00Z',
            'ratingsTotal' => 1452,
            'ratingsDigest' => 'digest',
        ], array_diff_key($later, ['ratingsExportedAt' => true]));
    }

    /**
     * @param non-empty-string $digest
     */
    private static function check(
        int $total = 1452,
        string $digest = 'digest',
        string $watchlist = '2026-12-01T10:00:00Z',
    ): ImdbCheck {
        return new ImdbCheck('ls0000001', $watchlist, $total, $digest);
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::NOW);
    }
}
