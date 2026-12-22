<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\Shared\ById;
use App\Infrastructure\InMemory\InMemoryExports;
use App\Infrastructure\InMemory\InMemoryNotices;
use App\Infrastructure\InMemory\InMemorySources;
use App\Infrastructure\InMemory\InMemoryTakeouts;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of fetching the `takeout` source (features/fetch_takeout.feature): FetchSource on it. */
final class FetchTakeoutContext implements Context
{
    private string $folder = '';

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly InMemoryTakeouts $takeouts,
        private readonly InMemoryExports $exports,
        private readonly InMemoryNotices $notices,
        private readonly TestClock $clock,
    ) {
    }

    #[Given('Google delivered :names')]
    public function googleDelivered(string $names): void
    {
        $this->takeouts->deliver(explode(', ', $names));
    }

    #[Given(':hours hours passed')]
    public function hoursPassed(int $hours): void
    {
        $this->clock->pass($hours * 3600);
    }

    #[Given('Drive stops answering after 1 move')]
    public function driveStops(): void
    {
        $this->takeouts->movesLeft = 1;
    }

    #[When('Drive answers again')]
    public function driveAnswers(): void
    {
        $this->takeouts->movesLeft = null;
    }

    #[Given('the takeout was fetched')]
    public function takeoutWasFetched(): void
    {
        $this->takeoutIsFetched();
        $this->exports->announced = [];
    }

    #[When('the takeout is fetched')]
    public function takeoutIsFetched(): void
    {
        Assert::isInstanceOf($this->pipelines->run(
            FetchSource::class,
            new ById(Named::source($this->sources, 'takeout')->id),
        ), Fetched::class);
    }

    #[When('the takeout is fetched the next day')]
    public function takeoutIsFetchedTheNextDay(): void
    {
        $this->clock->pass(86400);
        $this->takeoutIsFetched();
    }

    #[Then('/^the export of "takeout" at "([^"]+)" with (\d+) files? is announced$/')]
    public function exportIsAnnounced(string $path, int $files): void
    {
        Assert::same($this->exports->announced, ['sync.export.received photos']);
        $export = $this->exports->page(1, null, 'takeout')->exports[0];
        Assert::same([$export->name, $export->file->path, $export->rows], ['photos', $path, $files]);
        $this->folder = $path;
    }

    #[Then('that folder holds :names')]
    public function folderHolds(string $names): void
    {
        Assert::same($this->takeouts->inFolder($this->folder), explode(', ', $names));
    }

    #[Then('Takeout is empty')]
    public function nothingWaits(): void
    {
        Assert::same($this->takeouts->left(), []);
    }

    #[Then(':names waits in Takeout')]
    public function waits(string $names): void
    {
        Assert::same($this->takeouts->left(), explode(', ', $names));
    }

    #[Then('no takeout is announced')]
    public function noneAnnounced(): void
    {
        Assert::same($this->exports->announced, []);
    }

    #[Then('the takeout source works')]
    public function sourceWorks(): void
    {
        Assert::null(Named::source($this->sources, 'takeout')->status->failingSince);
    }

    #[Then('the owner is not told anything')]
    public function ownerIsNotTold(): void
    {
        Assert::same($this->notices->told, []);
    }
}
