<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A manga the owner is reading, as MyAnimeList has it, and what was found out about it on MangaUpdates: which series it
 * is there, or the ones the owner can choose from, and the release with the highest chapter.
 */
final readonly class Manga
{
    private const string SEARCH_AGAIN = '-7 days';

    /**
     * @param list<string> $names every title it goes by, the main and the English one first
     * @param list<MangaSeries> $candidates what the search gave when none of it was surely this manga
     */
    public function __construct(
        public int $id,
        public string $title,
        public ?string $englishTitle,
        public array $names,
        public string $format,
        public ?int $year,
        public int $chaptersRead,
        public ?MangaSeries $series = null,
        public array $candidates = [],
        public ?DateTimeImmutable $searchedAt = null,
        public ?MangaRelease $latest = null,
    ) {
    }

    /** The title shown: the English one where there is one. */
    public function shownTitle(): string
    {
        return $this->englishTitle ?? $this->title;
    }

    public function url(): string
    {
        return "https://myanimelist.net/manga/{$this->id}";
    }

    public function needsSearch(DateTimeImmutable $now): bool
    {
        return $this->series === null
            && ($this->searchedAt === null || $this->searchedAt <= $now->modify(self::SEARCH_AGAIN));
    }

    /**
     * The one of these that is surely this manga: a novel for a novel, a comic for a comic, with one of its titles.
     * Where several are, the one that started in the same year. Else null: a wrong alert is worse than none.
     *
     * @param list<MangaSeries> $found
     */
    public function theOneAmong(array $found): ?MangaSeries
    {
        $same = array_values(array_filter($found, fn (MangaSeries $one): bool => $this->isOfItsKind($one)
            && $one->isCalled($this->names)));
        if (count($same) > 1) {
            $same = array_values(array_filter(
                $same,
                fn (MangaSeries $one): bool => $this->year !== null && $one->year === $this->year,
            ));
        }

        return count($same) === 1 ? $same[0] : null;
    }

    /** @param list<MangaSeries> $found */
    public function searched(array $found, DateTimeImmutable $at): self
    {
        $series = $this->theOneAmong($found);
        $candidates = $series !== null ? [] : array_values(array_filter($found, $this->isOfItsKind(...)));

        return $this->with($series, $candidates, $at, null);
    }

    /** The owner says that it is this series. */
    public function chosenAs(MangaSeries $series): self
    {
        return $this->with($series, [], $this->searchedAt, null);
    }

    /**
     * What is new among its releases: whole chapters above the highest known. On the first look nothing is, as all of
     * it is known from then on.
     *
     * @param list<MangaRelease> $releases
     */
    public function newAmong(array $releases): ?NewChapters
    {
        $known = $this->known($releases)?->number();
        $numbers = $known === null ? [] : array_filter(
            array_map(static fn (MangaRelease $release): ?int => $release->number(), $releases),
            static fn (?int $number): bool => $number !== null && $number > $known,
        );
        $highest = self::highest($releases);

        return $numbers === [] || $highest === null
            ? null
            : new NewChapters(min($numbers), max($numbers), $highest);
    }

    /** @param list<MangaRelease> $releases */
    public function released(array $releases): self
    {
        $known = $this->known($releases);
        $highest = self::highest($releases);

        return $this->with(
            $this->series,
            $this->candidates,
            $this->searchedAt,
            $known !== null && ($highest === null || $highest->number() <= $known->number()) ? $known : $highest,
        );
    }

    /**
     * The release known as the highest, as it is now: a wrong number (`1990` for `199`) corrected on MangaUpdates
     * must not keep the later chapters quiet.
     *
     * @param list<MangaRelease> $releases
     */
    private function known(array $releases): ?MangaRelease
    {
        $now = array_find($releases, fn (MangaRelease $release): bool => $release->id === $this->latest?->id);

        return $now?->number() === null ? $this->latest : $now;
    }

    /**
     * The one with the highest chapter; of several the first one put there.
     *
     * @param list<MangaRelease> $releases
     */
    private static function highest(array $releases): ?MangaRelease
    {
        $highest = null;
        foreach ($releases as $release) {
            $number = $release->number();
            if (
                $number !== null && ($highest === null || $number > $highest->number()
                || ($number === $highest->number() && $release->at < $highest->at))
            ) {
                $highest = $release;
            }
        }

        return $highest;
    }

    private function isOfItsKind(MangaSeries $series): bool
    {
        return $series->isNovel() === str_contains($this->format, 'novel');
    }

    /** @param list<MangaSeries> $candidates */
    private function with(
        ?MangaSeries $series,
        array $candidates,
        ?DateTimeImmutable $searchedAt,
        ?MangaRelease $latest,
    ): self {
        return new self(
            $this->id,
            $this->title,
            $this->englishTitle,
            $this->names,
            $this->format,
            $this->year,
            $this->chaptersRead,
            $series,
            $candidates,
            $searchedAt,
            $latest,
        );
    }
}
