<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddFeed\AddFeed;
use App\Application\AddFeed\Data\NewFeed;
use App\Application\ChangeSource\ChangeSource;
use App\Application\ChangeSource\Data\SourceChanges;
use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\Shared\ById;
use App\Domain\FetchProblem;
use App\Domain\Item;
use App\Domain\ItemLink;
use App\Domain\NotAFeed;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\SourceNotFound;
use App\Infrastructure\InMemory\InMemoryAnnouncements;
use App\Infrastructure\InMemory\InMemoryFeeds;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemoryNotices;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * Steps more than one feature uses: the sources followed and what their feeds list before the
 * scenario's use case, and what is kept and announced after it.
 */
final class SourcesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemoryItems $items,
        private readonly InMemoryFeeds $feeds,
        private readonly InMemoryNotices $notices,
        private readonly InMemoryAnnouncements $announcements,
        private readonly TestClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('a day passed')]
    public function aDayPassed(): void
    {
        $this->clock->pass(86400);
    }

    #[Then('the owner is told :message')]
    public function theOwnerIsTold(string $message): void
    {
        Assert::same($this->notices->told, [$message]);
    }

    #[Then('the owner was told only once')]
    public function theOwnerWasToldOnlyOnce(): void
    {
        Assert::count($this->notices->told, 1);
    }

    #[Then('the owner was told nothing')]
    public function theOwnerWasToldNothing(): void
    {
        Assert::same($this->notices->told, []);
    }

    #[Then('the hub is told :announcements')]
    public function theHubIsTold(string $announcements): void
    {
        Assert::same(implode(', ', $this->announcements->made), $announcements);
    }

    #[Then('it is refused: :name is no feed')]
    public function itIsRefusedNoFeed(string $name): void
    {
        Assert::isInstanceOf($this->lastResult->value, NotAFeed::class);
        Assert::same($this->lastResult->value->name->asString(), $name);
    }

    #[Given('the owner added the feed :name at :url')]
    public function theOwnerAddedTheFeed(string $name, string $url): void
    {
        $source = $this->pipelines->run(AddFeed::class, new NewFeed($name, $url, ItemLink::Link, 1800, 200));
        Assert::isInstanceOf($source, Source::class);
    }

    #[Given('the feed of :name lists :titles')]
    public function theFeedLists(string $name, string $titles): void
    {
        $this->feeds->give($this->url($name), Named::feed($titles));
    }

    #[Given('the feed of :name is gone')]
    public function theFeedIsGone(string $name): void
    {
        $this->feeds->give($this->url($name), new FetchProblem(
            'The feed is not at this address any more (HTTP 404)',
            "Find the site's feed URL and change the source's URL.",
        ));
    }

    #[Given('the source :name was fetched')]
    public function theSourceWasFetched(string $name): void
    {
        $fetched = $this->pipelines->run(FetchSource::class, new ById(Named::source($this->sources, $name)->id));
        Assert::isInstanceOf($fetched, Fetched::class);
        // what this fetch announced is the scenario's past: its Then reads what the When announces
        $this->items->announced = [];
    }

    #[Given('the source :name keeps :count items')]
    public function theSourceKeeps(string $name, int $count): void
    {
        $changed = $this->pipelines->run(ChangeSource::class, new SourceChanges(
            Named::source($this->sources, $name)->id,
            keep: $count,
        ));
        Assert::isInstanceOf($changed, Source::class);
    }

    #[Given('the owner switched the source :name off')]
    public function theOwnerSwitchedTheSourceOff(string $name): void
    {
        $changed = $this->pipelines->run(ChangeSource::class, new SourceChanges(
            Named::source($this->sources, $name)->id,
            enabled: false,
        ));
        Assert::isInstanceOf($changed, Source::class);
    }

    #[Then('the items of :name are :titles')]
    public function theItemsAre(string $name, string $titles): void
    {
        Assert::same($this->titlesOf($name), Named::titles($titles));
    }

    #[Then('no item of :name is kept')]
    public function noItemIsKept(string $name): void
    {
        Assert::same($this->titlesOf($name), []);
    }

    #[Then('nothing is announced')]
    public function nothingIsAnnounced(): void
    {
        Assert::same($this->items->announced, []);
    }

    #[Then(':titles are announced')]
    public function areAnnounced(string $titles): void
    {
        Assert::same($this->items->announced, array_map(
            static fn (string $title): string => "sync.item.received $title",
            Named::titles($titles),
        ));
    }

    #[Then('the source :name is announcing')]
    public function theSourceIsAnnouncing(string $name): void
    {
        Assert::true(Named::source($this->sources, $name)->announcing);
    }

    #[Then('the source :name is not announcing')]
    public function theSourceIsNotAnnouncing(string $name): void
    {
        Assert::false(Named::source($this->sources, $name)->announcing);
    }

    #[Then('the source :name is followed')]
    public function theSourceIsFollowed(string $name): void
    {
        Named::source($this->sources, $name);
    }

    #[Then('the feeds followed are :names')]
    public function theFeedsFollowedAre(string $names): void
    {
        Assert::same(
            array_map(static fn (Source $source): string => $source->name->asString(), $this->feeds()),
            Named::titles($names),
        );
    }

    #[Then('no feed is followed')]
    public function noFeedIsFollowed(): void
    {
        Assert::same($this->feeds(), []);
    }

    #[Then('only one feed is followed')]
    public function onlyOneFeedIsFollowed(): void
    {
        Assert::count($this->feeds(), 1);
    }

    /** @return list<Source> the feeds among the sources (the coded `imdb` is always there) */
    private function feeds(): array
    {
        return array_values(array_filter(
            $this->sources->all(),
            static fn (Source $source): bool => $source->kind === SourceKind::Feed,
        ));
    }

    #[Then('the source is not found')]
    public function theSourceIsNotFound(): void
    {
        Assert::isInstanceOf($this->lastResult->value, SourceNotFound::class);
    }

    private function url(string $name): string
    {
        $url = Named::source($this->sources, $name)->feedUrl;
        Assert::notNull($url);

        return $url->asString();
    }

    /** @return list<string> the titles of the source's items, newest first */
    private function titlesOf(string $name): array
    {
        return array_map(
            static fn (Item $item): string => $item->title,
            $this->items->page(100, null, $name, null)->items,
        );
    }
}
