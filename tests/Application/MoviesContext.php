<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\Shared\ById;
use App\Domain\CinemaFilm;
use App\Domain\CinemaFilms;
use App\Domain\FetchProblem;
use App\Domain\ImdbList;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\ScheduledFilm;
use App\Domain\Trailer;
use App\Infrastructure\InMemory\InMemoryImdb;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemoryMovieTitles;
use App\Infrastructure\InMemory\InMemoryMovieTrailers;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** What the features about movies share: the IMDb watchlist, the cinema calendar and nCore's uploads, as kept. */
final class MoviesContext implements Context
{
    private int $uploads = 0;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemoryItems $items,
        private readonly InMemoryImdb $imdb,
        private readonly InMemoryMovieTitles $titles,
        private readonly InMemoryMovieTrailers $trailers,
        private readonly CinemaFilms $films,
        private readonly TestClock $clock,
    ) {
    }

    #[Given('the IMDb watchlist has')]
    public function watchlistHas(TableNode $table): void
    {
        $csv = "Position,Const,Description,Title,Original Title,Title Type,Year\n";
        foreach ($table->getHash() as $row) {
            $csv .= "1,{$row['imdb']},\"Looks good,\nsee it\",{$row['title']},{$row['title']},{$row['type']},"
                . "{$row['year']}\n";
            if ($row['hungarian'] !== '') {
                $this->titles->hungarian[$row['imdb']] = $row['hungarian'];
            }
        }
        $this->clock->pass(60);
        $this->imdb->see($this->clock->now()->format('c'), 0, sha1('none'));
        $this->imdb->holds(ImdbList::Watchlist, $csv);
        $this->fetch('imdb');
    }

    #[Given('another movie is called :title too')]
    public function anotherMovieIsCalled(string $title): void
    {
        $this->titles->shared[] = $title;
    }

    #[Given('TMDB does not answer')]
    public function tmdbDoesNotAnswer(): void
    {
        $this->titles->problem = new FetchProblem('TMDB did not answer', 'Wait.');
        $this->trailers->problem = $this->titles->problem;
    }

    #[Given('TMDB has the trailers')]
    public function tmdbHasTrailers(TableNode $table): void
    {
        $this->trailers->trailers = [];
        foreach ($table->getHash() as $row) {
            Assert::stringNotEmpty($row['video']);
            $dub = $row['dub'] === 'yes';
            $this->trailers->trailers[$row['imdb']][] = new Trailer(
                $row['video'],
                $row['name'],
                $dub ? 'hu' : 'en',
                new DateTimeImmutable($row['uploaded']),
                $dub,
            );
        }
    }

    #[Given('the cinema calendar has')]
    public function calendarHas(TableNode $table): void
    {
        $films = [];
        foreach ($table->getHash() as $row) {
            Assert::stringNotEmpty($row['title']);
            $films[] = new CinemaFilm($row['title'], new ScheduledFilm(
                $row['title'],
                $row['hungarian'] === '' ? null : $row['hungarian'],
                $row['opens'],
                [],
                'Example Film',
                null,
                $row['imdb'] === '' ? null : $row['imdb'],
            ));
        }
        $this->films->replace($films);
    }

    #[Given('the cinema calendar has no film')]
    public function calendarHasNone(): void
    {
        $this->films->replace([]);
    }

    #[Given('the movies were looked for')]
    #[When('the movies are looked for')]
    public function areLookedFor(): void
    {
        $this->clock->pass(60);
        $this->items->announced = [];
        $this->titles->asked = [];
        $this->trailers->asked = [];
        $this->fetch('movies');
    }

    #[When('the movies are looked for at :time')]
    public function areLookedForAt(string $time): void
    {
        $this->clock->pass(new DateTimeImmutable($time)->getTimestamp() - 60 - $this->clock->now()->getTimestamp());
        $this->areLookedFor();
    }

    #[Given(':title was uploaded to nCore')]
    public function wasUploaded(string $title): void
    {
        $this->isUploaded($title, 'Film (HUN HD)');
    }

    #[When(':title is uploaded to nCore as :category')]
    public function isUploaded(string $title, string $category): void
    {
        $this->clock->pass(60);
        $id = 'https://ncore.example/' . ++$this->uploads;
        $this->items->keepNew(
            Named::source($this->sources, 'ncore'),
            new IncomingItems([
                new IncomingItem($id, $title, $id, $this->clock->now(), ['category' => [$category]]),
            ]),
            $this->clock->now(),
        );
        $this->areLookedFor();
    }

    private function fetch(string $source): void
    {
        $fetched = $this->pipelines->run(FetchSource::class, new ById(Named::source($this->sources, $source)->id));
        Assert::isInstanceOf($fetched, Fetched::class);
    }
}
