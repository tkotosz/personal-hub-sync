<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\Shared\ById;
use App\Domain\MyAnimeListList;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemoryMyAnimeList;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of fetching the `myanimelist` source (features/fetch_myanimelist.feature): FetchSource on it. */
final class FetchMyAnimeListContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemoryMyAnimeList $myAnimeList,
        private readonly InMemoryItems $items,
        private readonly TestClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('on MyAnimeList the :list :title is :status, scored :score, at :unit :progress, changed at :at')]
    public function onMyAnimeList(
        string $list,
        string $title,
        string $status,
        int $score,
        string $unit,
        int $progress,
        string $at,
    ): void {
        $this->myAnimeList->entry(
            MyAnimeListList::from($list),
            crc32($title),
            $title,
            $status,
            $score,
            $progress,
            $at,
        );
    }

    #[Given('myanimelist was fetched')]
    public function myAnimeListWasFetched(): void
    {
        Assert::isInstanceOf($this->fetch(), Fetched::class);
        $this->items->announced = [];
        $this->myAnimeList->asked = [];
    }

    #[When('myanimelist is fetched')]
    public function myAnimeListIsFetched(): void
    {
        $this->clock->pass(60);
        $this->lastResult->value = $this->fetch();
    }

    #[Then('MyAnimeList was asked for :asked')]
    public function myAnimeListWasAskedFor(string $asked): void
    {
        Assert::same($this->myAnimeList->asked, Named::titles($asked));
    }

    private function fetch(): mixed
    {
        return $this->pipelines->run(FetchSource::class, new ById(Named::source($this->sources, 'myanimelist')->id));
    }
}
