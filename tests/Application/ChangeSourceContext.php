<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeSource\ChangeSource;
use App\Application\ChangeSource\Data\SourceChanges;
use App\Domain\Edition\Topic;
use App\Domain\InvalidFeedUrl;
use App\Domain\InvalidFetchInterval;
use App\Domain\InvalidKeepCount;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ChangeSource use case (features/change_source.feature). */
final class ChangeSourceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner switches the source :name off')]
    public function theOwnerSwitchesTheSourceOff(string $name): void
    {
        $this->change(new SourceChanges(Named::source($this->sources, $name)->id, enabled: false));
    }

    #[When('the owner switches a source that is not followed off')]
    public function theOwnerSwitchesASourceThatIsNotFollowedOff(): void
    {
        $this->change(new SourceChanges('01a27107-0000-7000-8000-000000000000', enabled: false));
    }

    #[When('the owner sets the source :name to be fetched every :seconds seconds, keeping :keep items')]
    public function theOwnerSetsTheSource(string $name, int $seconds, int $keep): void
    {
        $this->change(new SourceChanges(
            Named::source($this->sources, $name)->id,
            fetchEverySeconds: $seconds,
            keep: $keep,
        ));
    }

    #[When('the owner moves the source :name to :url')]
    public function theOwnerMovesTheSource(string $name, string $url): void
    {
        $this->change(new SourceChanges(Named::source($this->sources, $name)->id, feedUrl: $url));
    }

    #[When('the owner says that the source :name writes about :topic')]
    public function theOwnerSaysWhatItWritesAbout(string $name, string $topic): void
    {
        $this->change(new SourceChanges(Named::source($this->sources, $name)->id, topic: Topic::from($topic)));
    }

    #[Then('the source :name writes about :topic')]
    public function theSourceWritesAbout(string $name, string $topic): void
    {
        Assert::same(Named::source($this->sources, $name)->topic->value, $topic);
    }

    #[Then('the source :name is off')]
    public function theSourceIsOff(string $name): void
    {
        Assert::false(Named::source($this->sources, $name)->enabled);
    }

    #[Then('the source :name is on')]
    public function theSourceIsOn(string $name): void
    {
        Assert::true(Named::source($this->sources, $name)->enabled);
    }

    #[Then('the source :name is fetched every :seconds seconds, keeping :keep items')]
    public function theSourceIsFetchedEvery(string $name, int $seconds, int $keep): void
    {
        $source = Named::source($this->sources, $name);
        Assert::same($source->interval->seconds(), $seconds);
        Assert::same($source->keep->count(), $keep);
    }

    #[Then('/^the change is refused: (.+)$/')]
    public function theChangeIsRefused(string $reason): void
    {
        Assert::isInstanceOf($this->lastResult->value, match ($reason) {
            'the URL is invalid' => InvalidFeedUrl::class,
            'the interval is invalid' => InvalidFetchInterval::class,
            'the keep count is invalid' => InvalidKeepCount::class,
            default => throw new LogicException("No such reason: $reason"),
        });
    }

    private function change(SourceChanges $changes): void
    {
        $this->lastResult->value = $this->pipelines->run(ChangeSource::class, $changes);
    }
}
