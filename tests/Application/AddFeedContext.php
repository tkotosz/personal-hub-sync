<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddFeed\AddFeed;
use App\Application\AddFeed\Data\NewFeed;
use App\Domain\InvalidFeedUrl;
use App\Domain\InvalidFetchInterval;
use App\Domain\InvalidKeepCount;
use App\Domain\InvalidSourceName;
use App\Domain\ItemLink;
use App\Domain\Source;
use App\Domain\SourceNameTaken;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the AddFeed use case (features/add_feed.feature). */
final class AddFeedContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner adds the feed :name at :url')]
    public function theOwnerAddsTheFeed(string $name, string $url): void
    {
        $this->add($name, $url, 1800, 200);
    }

    #[When('the owner adds the feed :name at :url, its items\' page in their guid')]
    public function theOwnerAddsTheFeedWithItsPageInTheGuid(string $name, string $url): void
    {
        $this->lastResult->value = $this->pipelines->run(
            AddFeed::class,
            new NewFeed($name, $url, ItemLink::Guid, 1800, 200),
        );
    }

    #[When('the owner adds the feed :name at :url, fetched every :seconds seconds, keeping :keep items')]
    public function theOwnerAddsTheFeedWith(string $name, string $url, int $seconds, int $keep): void
    {
        $this->add($name, $url, $seconds, $keep);
    }

    #[Then('it is on, and not announcing yet')]
    public function itIsOnAndNotAnnouncingYet(): void
    {
        $source = $this->lastResult->value;
        Assert::isInstanceOf($source, Source::class);
        Assert::true($source->enabled);
        Assert::false($source->announcing);
        Assert::null($source->status->lastFetchAt);
    }

    #[Then('/^the feed is refused: (.+)$/')]
    public function theFeedIsRefused(string $reason): void
    {
        Assert::isInstanceOf($this->lastResult->value, match ($reason) {
            'the name is taken' => SourceNameTaken::class,
            'the name is invalid' => InvalidSourceName::class,
            'the URL is invalid' => InvalidFeedUrl::class,
            'the interval is invalid' => InvalidFetchInterval::class,
            'the keep count is invalid' => InvalidKeepCount::class,
            default => throw new LogicException("No such reason: $reason"),
        });
    }

    private function add(string $name, string $url, int $seconds, int $keep): void
    {
        $this->lastResult->value = $this->pipelines->run(
            AddFeed::class,
            new NewFeed($name, $url, ItemLink::Link, $seconds, $keep),
        );
    }
}
