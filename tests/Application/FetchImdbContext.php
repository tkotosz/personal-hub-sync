<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\Shared\ById;
use App\Infrastructure\InMemory\InMemoryExports;
use App\Infrastructure\InMemory\InMemoryFiles;
use App\Infrastructure\InMemory\InMemoryImdb;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of fetching the `imdb` source (features/fetch_imdb.feature): FetchSource on an export source. */
final class FetchImdbContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemoryImdb $imdb,
        private readonly InMemoryExports $exports,
        private readonly InMemoryFiles $files,
        private readonly TestClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('IMDb shows :total ratings with :newest newest, and the watchlist changed at :at')]
    public function imdbShows(int $total, string $newest, string $at): void
    {
        $this->imdb->see($at, $total, sha1($newest));
    }

    #[Given('IMDb refuses the login')]
    public function imdbRefusesTheLogin(): void
    {
        $this->imdb->refuse();
    }

    #[Given('imdb was fetched')]
    public function imdbWasFetched(): void
    {
        Assert::isInstanceOf($this->fetch(), Fetched::class);
        $this->exports->announced = [];
    }

    #[When('imdb is fetched')]
    public function imdbIsFetched(): void
    {
        $this->clock->pass(60);
        $this->imdb->exported = [];
        $this->files->saved = [];
        $this->lastResult->value = $this->fetch();
    }

    #[Given(':days days passed')]
    public function daysPassed(int $days): void
    {
        $this->clock->pass($days * 86400);
    }

    #[Then('the ratings and the watchlist are exported')]
    public function theRatingsAndTheWatchlistAreExported(): void
    {
        Assert::same($this->imdb->exported, ['ratings', 'watchlist']);
    }

    #[Then('only the ratings are exported')]
    public function onlyTheRatingsAreExported(): void
    {
        Assert::same($this->imdb->exported, ['ratings']);
    }

    #[Then('only the watchlist is exported')]
    public function onlyTheWatchlistIsExported(): void
    {
        Assert::same($this->imdb->exported, ['watchlist']);
    }

    #[Then('nothing is exported')]
    public function nothingIsExported(): void
    {
        Assert::same($this->imdb->exported, []);
    }

    #[Then('they are written to sync\/imdb\/exports\/ in the hub\'s files')]
    public function theyAreWrittenToFiles(): void
    {
        $paths = array_keys($this->files->saved);
        Assert::count($paths, 2);
        foreach ($paths as $path) {
            Assert::regex($path, '~^sync/imdb/exports/\d{4}-\d{2}-\d{2}-\d{6}-(ratings|watchlist)\.csv$~');
        }
    }

    #[Then('no export is announced')]
    public function noExportIsAnnounced(): void
    {
        Assert::same($this->exports->announced, []);
    }

    #[Then('the ratings export is announced')]
    public function theRatingsExportIsAnnounced(): void
    {
        Assert::same($this->exports->announced, ['sync.export.received ratings']);
    }

    private function fetch(): mixed
    {
        return $this->pipelines->run(FetchSource::class, new ById(Named::source($this->sources, 'imdb')->id));
    }
}
