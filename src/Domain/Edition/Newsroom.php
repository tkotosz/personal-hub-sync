<?php

declare(strict_types=1);

namespace App\Domain\Edition;

use App\Domain\ScheduledFilm;
use DateTimeImmutable;

/**
 * Makes an edition of what came in its time. The more papers wrote about a story, the higher it stands in its section;
 * of those as many wrote about, the papers take turns. Videos: one a channel, those that rarely upload first.
 */
final readonly class Newsroom
{
    /** an article can come late, but a feed just added also lists what is weeks old */
    private const string OLDEST = '-1 day';
    /** how papers file what somebody paid for */
    private const array PAID = ['pr-cikk', 'pr cikk', 'támogatott tartalom', 'szponzorált tartalom', 'promóció',
        'hirdetés', 'sponsored', 'sponsored content', 'advertisement'];
    private const int SUMMARY = 400;

    /**
     * @param list<Article> $articles
     * @param list<Video> $videos
     * @param list<ScheduledFilm> $films what opens on the day
     */
    public static function edition(
        EditionDay $day,
        DateTimeImmutable $at,
        array $articles,
        array $videos,
        array $films,
    ): Edition {
        $oldest = $day->from()->modify(self::OLDEST);
        $printed = array_values(array_filter(
            $articles,
            static fn (Article $one): bool => self::isPrinted($one, $oldest),
        ));
        $sections = [
            ...self::news(SameStory::group($printed)),
            Section::Videos->value => self::videos($videos),
            Section::Cinema->value => self::films($films),
        ];

        return new Edition(
            $day->asString(),
            $at,
            self::mixed(array_map(
                static fn (string $section, array $all): array
                    => array_slice($all, 0, Section::from($section)->room()),
                array_keys($sections),
                $sections,
            )),
            array_map(count(...), array_filter($sections, static fn (array $all): bool => $all !== [])),
        );
    }

    private static function isPrinted(Article $article, DateTimeImmutable $oldest): bool
    {
        return trim($article->title) !== ''
            && self::isWebAddress($article->url)
            && ($article->publishedAt === null || $article->publishedAt >= $oldest)
            && !str_ends_with(mb_strtolower(trim($article->title)), '(x)')
            && array_intersect(array_map(mb_strtolower(...), $article->categories), self::PAID) === [];
    }

    private static function isWebAddress(?string $url): bool
    {
        return $url !== null && (str_starts_with($url, 'https://') || str_starts_with($url, 'http://'));
    }

    /**
     * @param list<non-empty-list<Article>> $groups
     * @return array<value-of<Section>, list<Headline>> every story of each section, the best first
     */
    private static function news(array $groups): array
    {
        $byPapers = [];
        foreach ($groups as $group) {
            $section = self::sectionOf($group);
            if ($section === null) {
                continue;
            }
            $headline = self::headline($section, $group);
            $byPapers[$section->value][count($headline->papers)][] = $headline;
        }

        return array_map(static function (array $ranks): array {
            krsort($ranks);

            return array_merge(...array_map(self::inTurns(...), array_values($ranks)));
        }, $byPapers);
    }

    /**
     * The section most of its papers belong to; of two with as many, the one of the first article.
     *
     * @param non-empty-list<Article> $group
     */
    private static function sectionOf(array $group): ?Section
    {
        $papers = [];
        foreach ($group as $article) {
            $papers[$article->topic->value][$article->source] = true;
        }
        $counts = array_map(count(...), $papers);
        $topic = Topic::from((string) array_search(max($counts), $counts, true));

        return Section::of($topic);
    }

    /**
     * The story told by the section's latest article that has a summary, and one article of each other paper.
     *
     * @param non-empty-list<Article> $group
     */
    private static function headline(Section $section, array $group): Headline
    {
        usort($group, static fn (Article $a, Article $b): int
            => [Section::of($b->topic) === $section, $b->summary !== '', $b->firstSeenAt]
                <=> [Section::of($a->topic) === $section, $a->summary !== '', $a->firstSeenAt]);
        $lead = $group[0];
        $papers = [];
        foreach ($group as $article) {
            if ($article->source !== $lead->source) {
                $papers[$article->source] ??= new Paper($article->source, trim($article->title), $article->url ?? '');
            }
        }

        return new Headline(
            $section,
            trim($lead->title),
            self::summary($lead->summary),
            $lead->source,
            $lead->url,
            $lead->publishedAt ?? $lead->firstSeenAt,
            array_values($papers),
        );
    }

    /** The summary without the line WordPress puts under it. */
    private static function summary(string $text): string
    {
        foreach ([' first appeared on ', ' appeared first on '] as $line) {
            $end = mb_strrpos($text, $line);
            $start = $end === false ? false : mb_strrpos(mb_substr($text, 0, $end), 'The post ');
            if ($start !== false) {
                $text = mb_substr($text, 0, $start);
            }
        }

        return mb_strimwidth(trim($text), 0, self::SUMMARY, '…');
    }

    /**
     * The latest of each source, then the next one of each.
     *
     * @param list<Headline> $headlines
     * @return list<Headline>
     */
    private static function inTurns(array $headlines): array
    {
        usort($headlines, static fn (Headline $a, Headline $b): int => $b->publishedAt <=> $a->publishedAt);
        $turns = [];
        $taken = [];
        foreach ($headlines as $headline) {
            $turn = $taken[$headline->source] ?? 0;
            $taken[$headline->source] = $turn + 1;
            $turns[$turn][] = $headline;
        }

        return array_merge(...array_values($turns));
    }

    /**
     * @param list<Video> $videos
     * @return list<Headline> the latest of each channel, then the next one of each
     */
    private static function videos(array $videos): array
    {
        usort($videos, static fn (Video $a, Video $b): int
            => [$a->uploadsLately, $b->publishedAt] <=> [$b->uploadsLately, $a->publishedAt]);
        $turns = [];
        $taken = [];
        foreach ($videos as $video) {
            $turn = $taken[$video->channelId] ?? 0;
            $taken[$video->channelId] = $turn + 1;
            $turns[$turn][] = new Headline(
                Section::Videos,
                $video->title,
                '',
                $video->channel,
                $video->url,
                $video->publishedAt,
            );
        }

        return array_merge(...array_values($turns));
    }

    /**
     * @param list<ScheduledFilm> $films
     * @return list<Headline>
     */
    private static function films(array $films): array
    {
        return array_map(static fn (ScheduledFilm $film): Headline => new Headline(
            Section::Cinema,
            $film->title(),
            implode(' · ', $film->genres),
            '',
            $film->imdbId === null ? null : "https://www.imdb.com/title/{$film->imdbId}/",
            null,
        ), $films);
    }

    /**
     * The sections mixed evenly, each in its own order, so that the pile does not start with six of one kind.
     *
     * @param list<list<Headline>> $sections
     * @return list<Headline>
     */
    private static function mixed(array $sections): array
    {
        $places = [];
        foreach ($sections as $number => $headlines) {
            foreach ($headlines as $i => $headline) {
                $places[] = [($i + 0.5) / count($headlines), $number, $headline];
            }
        }
        usort($places, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_column($places, 2);
    }
}
