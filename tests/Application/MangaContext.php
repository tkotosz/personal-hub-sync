<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChooseMangaSeries\ChooseMangaSeries;
use App\Application\ChooseMangaSeries\Data\MangaSeriesChoice;
use App\Application\ChooseMangaSeries\Error\SeriesNotOffered;
use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\ListManga\Data\MangaBeingRead;
use App\Application\ListManga\Data\MangaQuery;
use App\Application\ListManga\ListManga;
use App\Application\Shared\ById;
use App\Domain\FetchProblem;
use App\Domain\Manga;
use App\Domain\MangaRelease;
use App\Domain\MangaSeries;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemoryMangaUpdates;
use App\Infrastructure\InMemory\InMemoryMyAnimeList;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of features/fetch_manga.feature: FetchSource on `manga`, ListManga and ChooseMangaSeries. */
final class MangaContext implements Context
{
    private int $releases = 0;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemoryItems $items,
        private readonly InMemoryMyAnimeList $myAnimeList,
        private readonly InMemoryMangaUpdates $mangaUpdates,
        private readonly TestClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the owner is reading')]
    public function isReading(TableNode $table): void
    {
        $this->myAnimeList->manga = array_map(static fn (array $row): Manga => new Manga(
            (int) $row['id'],
            $row['title'],
            $row['english'] === '' ? null : $row['english'],
            array_values(array_filter(
                [$row['title'], $row['english']],
                static fn (string $title): bool => $title !== '',
            )),
            $row['format'],
            (int) $row['year'],
            (int) $row['read'],
        ), $table->getHash());
        $this->fetch('myanimelist');
    }

    #[Given('MangaUpdates knows')]
    public function mangaUpdatesKnows(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $this->mangaUpdates->series[] = new MangaSeries(
                (int) $row['id'],
                $row['title'],
                $row['title'],
                $row['type'],
                (int) $row['year'],
                "https://www.mangaupdates.com/series/{$row['id']}",
            );
        }
    }

    #[Given(':group released chapter :chapter of :series')]
    public function released(string $group, string $chapter, int $series): void
    {
        $this->clock->pass(60);
        $this->mangaUpdates->releases[$series] = [
            new MangaRelease(++$this->releases, $chapter, [$group], $this->clock->now()),
            ...($this->mangaUpdates->releases[$series] ?? []),
        ];
    }

    #[When('the last release of :series is corrected to :chapter')]
    public function isCorrected(int $series, string $chapter): void
    {
        $releases = $this->mangaUpdates->releases[$series] ?? [];
        Assert::notEmpty($releases);
        $releases[0] = new MangaRelease($releases[0]->id, $chapter, $releases[0]->groups, $releases[0]->at);
        $this->mangaUpdates->releases[$series] = $releases;
    }

    #[When('MangaUpdates does not answer')]
    public function doesNotAnswer(): void
    {
        $this->mangaUpdates->problem = new FetchProblem('MangaUpdates did not answer', 'Wait.');
    }

    #[When('MangaUpdates answers again')]
    public function answersAgain(): void
    {
        $this->mangaUpdates->problem = null;
    }

    #[Given('the manga were looked at')]
    #[When('the manga are looked at')]
    public function areLookedAt(): void
    {
        $this->clock->pass(60);
        $this->items->announced = [];
        $this->mangaUpdates->searched = [];
        $this->fetch('manga');
    }

    #[When('the owner chooses :series for :title')]
    public function chooses(int $series, string $title): void
    {
        $this->lastResult->value = $this->pipelines->run(
            ChooseMangaSeries::class,
            new MangaSeriesChoice($this->manga($title)->id, $series),
        );
    }

    #[Then('the choice is refused')]
    public function isRefused(): void
    {
        Assert::isInstanceOf($this->lastResult->value, SeriesNotOffered::class);
    }

    #[Then('of the manga :title is told')]
    public function isTold(string $title): void
    {
        Assert::same($this->items->announced, ['sync.item.received ' . str_replace(' - ', ', ', $title)]);
    }

    #[Then('nothing is told of the manga')]
    public function nothingIsTold(): void
    {
        Assert::same($this->items->announced, []);
    }

    #[Then(':title is not found, with :series to choose from')]
    public function isNotFound(string $title, string $series): void
    {
        $manga = $this->manga($title);
        Assert::null($manga->series);
        Assert::same(
            array_map(static fn (MangaSeries $one): string => $one->title, $manga->candidates),
            Named::titles($series),
        );
    }

    #[Then(':title is :series on MangaUpdates, at chapter :chapter')]
    public function isFound(string $title, string $series, string $chapter): void
    {
        $manga = $this->manga($title);
        Assert::same([$manga->series?->title, $manga->latest?->chapter], [$series, $chapter]);
    }

    #[Then('MangaUpdates was asked for :titles')]
    public function wasAskedFor(string $titles): void
    {
        Assert::same($this->mangaUpdates->searched, Named::titles($titles));
    }

    private function manga(string $title): Manga
    {
        $reading = $this->pipelines->run(ListManga::class, new MangaQuery());
        Assert::isInstanceOf($reading, MangaBeingRead::class);
        $manga = array_find($reading->manga, static fn (Manga $one): bool => $one->shownTitle() === $title);
        Assert::notNull($manga);

        return $manga;
    }

    private function fetch(string $source): void
    {
        $fetched = $this->pipelines->run(FetchSource::class, new ById(Named::source($this->sources, $source)->id));
        Assert::isInstanceOf($fetched, Fetched::class);
    }
}
