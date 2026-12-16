<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\Shared\ById;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemorySources;
use App\Infrastructure\InMemory\InMemorySteam;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of fetching the `steam` source (features/fetch_steam.feature): FetchSource on it. */
final class FetchSteamContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemorySteam $steam,
        private readonly InMemoryItems $items,
        private readonly TestClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('on Steam the owner has :name played :minutes minutes')]
    public function onSteamTheOwnerHas(string $name, int $minutes): void
    {
        $this->steam->game(crc32($name), $name, $minutes);
    }

    #[Given('steam was fetched')]
    public function steamWasFetched(): void
    {
        Assert::isInstanceOf($this->fetch(), Fetched::class);
        $this->items->announced = [];
    }

    #[When('steam is fetched')]
    public function steamIsFetched(): void
    {
        $this->clock->pass(60);
        $this->lastResult->value = $this->fetch();
    }

    private function fetch(): mixed
    {
        return $this->pipelines->run(FetchSource::class, new ById(Named::source($this->sources, 'steam')->id));
    }
}
