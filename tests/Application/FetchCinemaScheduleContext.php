<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\ListReleases\ListReleases;
use App\Application\ListReleases\Region;
use App\Application\Shared\ById;
use App\Domain\Calendar;
use App\Domain\CinemaEdition;
use App\Domain\CinemaSchedule;
use App\Domain\FetchProblem;
use App\Domain\Item;
use App\Domain\ScheduledFilm;
use App\Infrastructure\InMemory\InMemoryCinemaSchedule;
use App\Infrastructure\InMemory\InMemoryItems;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of fetching the `hucinema` source (features/fetch_cinema_schedule.feature): FetchSource on it. */
final class FetchCinemaScheduleContext implements Context
{
    private int $edition = 0;
    /** how many items were there before the fetch the scenario is about */
    private int $before = 0;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemoryItems $items,
        private readonly InMemoryCinemaSchedule $schedule,
        private readonly TestClock $clock,
    ) {
    }

    #[Given('the cinema schedule lists')]
    public function scheduleLists(TableNode $table): void
    {
        $films = [];
        foreach ($table->getHash() as $row) {
            Assert::stringNotEmpty($row['title']);
            $imdb = $row['imdb'];
            $films[] = new ScheduledFilm(
                $row['title'],
                null,
                $row['opens'],
                ['Drama'],
                'Example Film',
                null,
                $imdb === '' ? null : $imdb,
            );
        }
        ++$this->edition;
        $this->schedule->published = new CinemaEdition("edition {$this->edition}", $this->clock->now(), $films);
    }

    #[Given('the site of the cinema schedule is down')]
    public function siteIsDown(): void
    {
        $this->schedule->published = new FetchProblem('filmforgalmazok.hu did not answer', 'Wait.');
    }

    #[Given('the cinema schedule was fetched')]
    public function scheduleWasFetched(): void
    {
        $this->scheduleIsFetched();
    }

    #[When('the cinema schedule is fetched')]
    public function scheduleIsFetched(): void
    {
        $this->before = count($this->told());
        $fetched = $this->pipelines->run(FetchSource::class, new ById(CinemaSchedule::SOURCE_ID));
        Assert::isInstanceOf($fetched, Fetched::class);
    }

    #[When('the cinema schedule is fetched the next day')]
    public function scheduleIsFetchedTheNextDay(): void
    {
        $this->clock->pass(86400);
        $this->scheduleIsFetched();
    }

    #[Then('of the cinema calendar :changes is told')]
    public function isTold(string $changes): void
    {
        $told = array_slice($this->told(), $this->before);
        Assert::same(implode(', ', $told), $changes);
        // told means announced: a rule can start from it
        Assert::count($this->items->announced, $this->before + count($told));
    }

    #[Then('/^nothing (?:more )?is told of the cinema calendar$/')]
    public function nothingIsTold(): void
    {
        Assert::same(array_slice($this->told(), $this->before), []);
    }

    #[Then('the Hungarian calendar is :films')]
    public function calendarIs(string $films): void
    {
        $calendar = $this->pipelines->run(ListReleases::class, new Region('HU'));
        Assert::isInstanceOf($calendar, Calendar::class);
        $listed = [];
        foreach ($calendar->films as $film) {
            Assert::string($film['title']);
            Assert::string($film['day']);
            $listed[] = "{$film['title']} {$film['day']}";
        }
        Assert::same(implode(', ', $listed), $films);
    }

    #[Then('the cinema schedule has the problem :message')]
    public function hasTheProblem(string $message): void
    {
        $status = Named::source($this->sources, 'hucinema')->status;
        Assert::notNull($status->failingSince);
        Assert::same($status->lastProblem?->message, $message);
    }

    #[Then('the cinema schedule has no problem')]
    public function hasNoProblem(): void
    {
        Assert::null(Named::source($this->sources, 'hucinema')->status->failingSince);
    }

    /** @return list<string> what was told of the calendar so far, oldest first */
    private function told(): array
    {
        return array_reverse(array_map(
            static function (Item $item): string {
                $field = static fn (string $name): string => $item->fields[$name][0] ?? '';
                $was = $field('previousDay');

                return "{$field('change')} {$item->title} {$field('day')}" . ($was === '' ? '' : " (was $was)");
            },
            $this->items->page(100, null, 'hucinema', null)->items,
        ));
    }
}
