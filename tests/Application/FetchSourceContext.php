<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FetchSource\FetchSource;
use App\Application\Shared\ById;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\ItemLink;
use App\Infrastructure\InMemory\InMemoryFeeds;
use App\Infrastructure\InMemory\InMemoryNCore;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the FetchSource use case (features/fetch_source.feature). */
final class FetchSourceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemoryFeeds $feeds,
        private readonly InMemoryNCore $ncore,
        private readonly TestClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the source :name is fetched')]
    public function theSourceIsFetched(string $name): void
    {
        // a fetch a minute after whatever came before it
        $this->clock->pass(60);
        $this->lastResult->value = $this->pipelines->run(
            FetchSource::class,
            new ById(Named::source($this->sources, $name)->id),
        );
    }

    #[When('a source that is not followed is fetched')]
    public function aSourceThatIsNotFollowedIsFetched(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            FetchSource::class,
            new ById('01a27107-0000-7000-8000-000000000000'),
        );
    }

    #[Then('the feed of :name is read taking its items\' page from their guid')]
    public function theFeedIsReadTakingItsItemsPageFromTheirGuid(string $name): void
    {
        $this->theSourceIsFetched($name);
        Assert::same($this->feeds->itemLinks, [ItemLink::Guid]);
    }

    #[Then('the source :name is failing since its last fetch')]
    public function theSourceIsFailingSinceItsLastFetch(string $name): void
    {
        $status = Named::source($this->sources, $name)->status;
        Assert::notNull($status->failingSince);
        Assert::eq($status->failingSince, $status->lastFetchAt);
        Assert::null($status->lastSuccessAt);
    }

    #[Then('the source :name is not failing')]
    public function theSourceIsNotFailing(string $name): void
    {
        $status = Named::source($this->sources, $name)->status;
        Assert::null($status->failingSince);
        Assert::eq($status->lastSuccessAt, $status->lastFetchAt);
    }

    #[Then('its last problem says :message')]
    public function itsLastProblemSays(string $message): void
    {
        $problem = Named::source($this->sources, 'telex')->status->lastProblem;
        Assert::notNull($problem);
        Assert::same($problem->message, $message);
        Assert::notEmpty($problem->whatToDo);
    }

    #[Given('nCore lists :title')]
    public function ncoreLists(string $title): void
    {
        $page = 'https://ncore.pro/torrents.php?action=details&id=' . crc32($title);
        $this->ncore->answer = new IncomingItems([new IncomingItem($page, $title, $page, null)]);
    }
}
