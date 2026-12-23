<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Infrastructure\InMemory\InMemoryItems;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** The steps of fetching the `anime` source (features/fetch_anime.feature): what its last fetch told. */
final readonly class FetchAnimeContext implements Context
{
    public function __construct(private InMemoryItems $items)
    {
    }

    #[Then('of the anime :title is told')]
    public function isTold(string $title): void
    {
        // told means announced: a rule can start from it
        Assert::same($this->items->announced, ["sync.item.received $title"]);
    }

    #[Then('nothing is told of the anime')]
    public function nothingIsTold(): void
    {
        Assert::same($this->items->announced, []);
    }
}
