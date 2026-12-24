<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Edition\Article;
use App\Domain\Edition\Edition;
use App\Domain\Edition\EditionDay;
use App\Domain\Edition\Headline;
use App\Domain\Edition\Meaning;
use App\Domain\Edition\Newsroom;
use App\Domain\Edition\SameStory;
use App\Domain\Edition\Topic;
use App\Domain\Edition\Video;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The morning edition's own rules, where the scenarios of make_edition.feature don't reach. */
final class EditionTest extends TestCase
{
    #[DataProvider('moments')]
    public function testAnEditionsDayChangesAtEightInBudapest(
        string $now,
        string $day,
        string $from,
        string $until,
    ): void {
        $edition = EditionDay::at(new DateTimeImmutable($now));

        self::assertSame($day, $edition->asString());
        self::assertEquals(new DateTimeImmutable($from), $edition->from());
        self::assertEquals(new DateTimeImmutable($until), $edition->until());
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function moments(): iterable
    {
        yield 'before eight' => ['2026-12-21T06:59:59Z', '2026-12-20', '2026-12-19T07:00:00Z', '2026-12-20T07:00:00Z'];
        yield 'at eight' => ['2026-12-21T07:00:00Z', '2026-12-21', '2026-12-20T07:00:00Z', '2026-12-21T07:00:00Z'];
        yield 'the clocks go forward: 23 hours'
            => ['2027-03-28T06:00:00Z', '2027-03-28', '2027-03-27T07:00:00Z', '2027-03-28T06:00:00Z'];
    }

    public function testStoriesAreGroupedByWhatIsLeftOfTheirMeaningWithoutWhatTheDayHasInCommon(): void
    {
        // the first number is what every article has in common: as they are, any two are 0.9 alike and more
        $groups = SameStory::group([
            self::article('a', [3.0, 1.0, 0.0, 0.0]),
            self::article('b', [3.0, 0.0, 1.0, 0.0]),
            self::article('c', [3.0, 0.9, 0.1, 0.0]),
            self::article('d', [3.0, 0.0, 0.0, 1.0]),
        ]);

        self::assertSame([['a', 'c'], ['b'], ['d']], self::titles($groups));
    }

    public function testArticlesWithoutAMeaningStandAloneUnlessTheirTitleIsTheSame(): void
    {
        $groups = SameStory::group([self::article('Snow'), self::article('Rain'), self::article('snow ')]);

        self::assertSame([['Snow', 'snow '], ['Rain']], self::titles($groups));
        self::assertSame([], SameStory::group([]));
    }

    public function testMeaningsOfTwoModelsAreNotCompared(): void
    {
        $groups = SameStory::group([
            self::article('a', [1.0, 0.0]),
            self::article('b', [0.0, 1.0]),
            self::article('c', [1.0, 0.0], model: 'older'),
        ]);

        self::assertSame([['a'], ['b'], ['c']], self::titles($groups));
    }

    public function testADayWithNothingIsAnEmptyEdition(): void
    {
        $edition = self::edition([]);

        self::assertSame([], $edition->headlines);
        self::assertSame([], $edition->found);
    }

    public function testAnArticleThatCannotBeOpenedOrIsOldIsLeftOut(): void
    {
        $edition = self::edition([
            self::article('no page', url: null),
            self::article('a script', url: 'javascript:alert(1)'),
            self::article(' '),
            self::article('weeks old', publishedAt: '2026-12-01T10:00:00Z'),
            self::article('late', publishedAt: '2026-12-19T10:00:00Z'),
        ]);

        self::assertSame(['late'], self::headlines($edition));
    }

    public function testPapersTakeTurnsAmongStoriesOfTheSameRank(): void
    {
        $edition = self::edition([
            self::article('n1', source: 'north', publishedAt: '2026-12-20T10:00:00Z'),
            self::article('s1', source: 'south', publishedAt: '2026-12-20T08:00:00Z'),
            self::article('n2', source: 'north', publishedAt: '2026-12-20T12:00:00Z'),
            self::article('n3', source: 'north', publishedAt: '2026-12-20T11:00:00Z'),
        ]);

        self::assertSame(['n2', 's1', 'n3', 'n1'], self::headlines($edition));
    }

    public function testASummaryIsCutAndLosesTheLineWordPressAdds(): void
    {
        $edition = self::edition([
            self::article('a', summary: 'What happened. The post A title first appeared on Example Blog .'),
            self::article('b', summary: str_repeat('word ', 200)),
        ]);
        $summaries = array_column($edition->headlines, 'summary', 'title');

        self::assertSame('What happened.', $summaries['a']);
        self::assertSame(400, mb_strlen($summaries['b']));
    }

    public function testVideosOfChannelsThatRarelyUploadComeFirst(): void
    {
        $video = static fn (string $channel, string $title, int $lately): Video => new Video(
            $channel,
            $channel,
            $title,
            'https://www.youtube.com/watch?v=made-up',
            new DateTimeImmutable('2026-12-20T10:00:00Z'),
            $lately,
        );
        $edition = Newsroom::edition(self::day(), self::day()->until(), [], [
            $video('daily', 'd1', 60),
            $video('daily', 'd2', 60),
            $video('rare', 'r1', 1),
            $video('weekly', 'w1', 4),
        ], []);

        self::assertSame(['r1', 'w1', 'd1', 'd2'], self::headlines($edition));
    }

    /** @param list<Article> $articles */
    private static function edition(array $articles): Edition
    {
        return Newsroom::edition(self::day(), self::day()->until(), $articles, [], []);
    }

    private static function day(): EditionDay
    {
        return EditionDay::at(new DateTimeImmutable('2026-12-21T07:00:00Z'));
    }

    /**
     * @param non-empty-list<float>|null $direction
     * @param non-empty-string $model
     */
    private static function article(
        string $title,
        ?array $direction = null,
        string $model = 'example',
        string $source = 'north',
        string $summary = '',
        ?string $url = 'https://north.example/1',
        string $publishedAt = '2026-12-20T10:00:00Z',
    ): Article {
        return new Article(
            $source,
            Topic::Hungary,
            $title,
            $summary,
            $url,
            new DateTimeImmutable($publishedAt),
            new DateTimeImmutable('2026-12-20T12:00:00Z'),
            [],
            $direction === null ? null : new Meaning($model, $direction),
        );
    }

    /**
     * @param list<non-empty-list<Article>> $groups
     * @return list<list<string>>
     */
    private static function titles(array $groups): array
    {
        return array_map(static fn (array $group): array => array_column($group, 'title'), $groups);
    }

    /** @return list<string> */
    private static function headlines(Edition $edition): array
    {
        return array_map(static fn (Headline $headline): string => $headline->title, $edition->headlines);
    }
}
