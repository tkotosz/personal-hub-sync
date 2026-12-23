<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\Shared\ById;
use App\Domain\Anime;
use App\Domain\AnimeListStatus;
use App\Domain\AnimeSeason;
use App\Domain\AnimeUploads;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\ItemLink;
use App\Domain\KeepCount;
use App\Domain\Source;
use App\Domain\SourceName;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemoryMyAnimeList;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** What the features about anime share: MyAnimeList's anime, read by its source, and the uploads of the source nyaa. */
final class AnimeContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemoryItems $items,
        private readonly InMemoryMyAnimeList $myAnimeList,
        private readonly TestClock $clock,
    ) {
    }

    #[Given('it is :time')]
    public function itIs(string $time): void
    {
        $this->clock->pass(new DateTimeImmutable($time)->getTimestamp() - $this->clock->now()->getTimestamp());
        $this->sources->addCoded($this->clock->now());
    }

    #[Given(':days days pass')]
    public function daysPass(int $days): void
    {
        $this->clock->pass($days * 86400);
    }

    #[Given('MyAnimeList knows the anime')]
    public function myAnimeListKnows(TableNode $table): void
    {
        $season = AnimeSeason::at($this->clock->now())->next();
        $this->myAnimeList->anime = [];
        $anime = [];
        foreach ($table->getHash() as $row) {
            $list = match ($row['list']) {
                'watching' => AnimeListStatus::Watching,
                'planned' => AnimeListStatus::Planned,
                default => null,
            };
            $one = self::anime($row, $list);
            if ($list !== null) {
                $this->myAnimeList->anime[] = $one;
            }
            $anime[] = self::anime($row, null);
        }
        $this->myAnimeList->seasons = ["{$season->name()} {$season->year}" => $anime];
        $this->fetch('myanimelist');
    }

    #[Given('MyAnimeList knows no anime')]
    public function myAnimeListKnowsNone(): void
    {
        $this->myAnimeList->anime = [];
        $this->myAnimeList->seasons = [];
        $this->fetch('myanimelist');
    }

    #[Given('MyAnimeList does not give its seasons')]
    public function myAnimeListGivesNoSeasons(): void
    {
        $this->myAnimeList->seasonsProblem = new FetchProblem('MyAnimeList did not answer', 'Wait.');
        $this->fetch('myanimelist');
    }

    #[Given('the owner is now watching :title')]
    public function isNowWatching(string $title): void
    {
        $this->myAnimeList->anime = array_map(static fn (Anime $one): Anime => $one->shownTitle() !== $title
            ? $one
            : new Anime(
                $one->id,
                $one->title,
                $one->englishTitle,
                $one->names,
                $one->format,
                $one->startsOn,
                $one->endsOn,
                $one->finished,
                AnimeListStatus::Watching,
            ), $this->myAnimeList->anime);
        $this->fetch('myanimelist');
    }

    #[Given('the anime were looked for')]
    public function wereLookedFor(): void
    {
        $this->areLookedFor();
    }

    #[When('the anime are looked for')]
    public function areLookedFor(): void
    {
        $this->clock->pass(60);
        $this->items->announced = [];
        $this->fetch('anime');
    }

    #[Given(':title was uploaded')]
    public function wasUploaded(string $title): void
    {
        $this->isUploaded($title);
    }

    #[When(':title is uploaded')]
    public function isUploaded(string $title): void
    {
        Assert::stringNotEmpty($title);
        $this->clock->pass(60);
        $this->items->keepNew(
            $this->nyaa(),
            new IncomingItems([
                new IncomingItem($title, $title, 'https://nyaa.example/view/1', $this->clock->now()),
            ]),
            $this->clock->now(),
        );
        $this->areLookedFor();
    }

    #[Then('the source :name has the problem :message')]
    public function hasTheProblem(string $name, string $message): void
    {
        Assert::same(Named::source($this->sources, $name)->status->lastProblem?->message, $message);
    }

    private function fetch(string $source): void
    {
        $fetched = $this->pipelines->run(FetchSource::class, new ById(Named::source($this->sources, $source)->id));
        Assert::isInstanceOf($fetched, Fetched::class);
    }

    private function nyaa(): Source
    {
        $name = SourceName::from(AnimeUploads::SOURCE);
        $url = FeedUrl::from('https://nyaa.example/rss');
        $interval = FetchInterval::from(900);
        $keep = KeepCount::from(200);
        Assert::isInstanceOf($name, SourceName::class);
        Assert::isInstanceOf($url, FeedUrl::class);
        Assert::isInstanceOf($interval, FetchInterval::class);
        Assert::isInstanceOf($keep, KeepCount::class);

        return $this->sources->named($name)
            ?? $this->sources->addFeed($name, $url, ItemLink::Guid, $interval, $keep, $this->clock->now());
    }

    /** @param array<string, string> $row */
    private static function anime(array $row, ?AnimeListStatus $list): Anime
    {
        $english = $row['english'] === '' ? null : $row['english'];

        return new Anime(
            (int) $row['id'],
            $row['title'],
            $english,
            $english === null ? [$row['title']] : [$row['title'], $english],
            $row['format'],
            $row['starts'],
            null,
            false,
            $list,
            $list === null ? 0 : (int) $row['watched'],
        );
    }
}
