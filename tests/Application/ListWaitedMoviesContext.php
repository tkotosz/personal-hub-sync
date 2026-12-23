<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListWaitedMovies\Data\MoviesWaitedFor;
use App\Application\ListWaitedMovies\Data\WaitedMoviesQuery;
use App\Application\ListWaitedMovies\ListWaitedMovies;
use App\Domain\WaitedMovie;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of features/list_waited_movies.feature: ListWaitedMovies. */
final readonly class ListWaitedMoviesContext implements Context
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    #[Then('the movies waited for are')]
    public function areWaitedFor(TableNode $table): void
    {
        $waited = $this->pipelines->run(ListWaitedMovies::class, new WaitedMoviesQuery());
        Assert::isInstanceOf($waited, MoviesWaitedFor::class);
        Assert::same(array_map(static fn (WaitedMovie $movie): array => [
            'title' => $movie->shownTitle(),
            'opens' => $movie->opensOn ?? '',
            'upload' => $movie->release ?? '',
        ], $waited->movies), $table->getHash());
    }
}
