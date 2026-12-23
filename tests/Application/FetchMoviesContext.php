<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemoryMovieTitles;
use App\Infrastructure\InMemory\InMemoryMovieTrailers;
use App\Tests\Support\Named;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** The steps of fetching the `movies` source (features/fetch_movies.feature): what its last fetch told and asked. */
final readonly class FetchMoviesContext implements Context
{
    public function __construct(
        private InMemoryItems $items,
        private InMemoryMovieTitles $titles,
        private InMemoryMovieTrailers $trailers,
    ) {
    }

    #[Then('of the movies :titles is told')]
    public function isTold(string $titles): void
    {
        // told means announced: a rule can start from it
        Assert::same($this->items->announced, array_map(
            static fn (string $title): string => "sync.item.received $title",
            Named::titles($titles),
        ));
    }

    #[Then('nothing is told of the movies')]
    public function nothingIsTold(): void
    {
        Assert::same($this->items->announced, []);
    }

    #[Then('titles were asked for of :movies')]
    public function titlesWereAskedForOf(string $movies): void
    {
        Assert::same($this->titles->asked, Named::titles($movies));
    }

    #[Then('trailers were asked for of :movies')]
    public function trailersWereAskedForOf(string $movies): void
    {
        Assert::same($this->trailers->asked, Named::titles($movies));
    }
}
