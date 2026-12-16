<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FindDueSources\Data\DueQuery;
use App\Application\FindDueSources\Data\DueSources;
use App\Application\FindDueSources\FindDueSources;
use App\Domain\Source;
use App\Tests\Support\Named;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the FindDueSources use case (features/find_due_sources.feature). */
final class FindDueSourcesContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly TestClock $clock)
    {
    }

    #[When(':seconds seconds pass')]
    public function secondsPass(int $seconds): void
    {
        $this->clock->pass($seconds);
    }

    #[When(':seconds second passes')]
    public function aSecondPasses(int $seconds): void
    {
        $this->clock->pass($seconds);
    }

    #[Then('the sources due are :names')]
    public function theSourcesDueAre(string $names): void
    {
        Assert::same($this->due(), Named::titles($names));
    }

    #[Then('no source is due')]
    public function noSourceIsDue(): void
    {
        Assert::same($this->due(), []);
    }

    /** @return list<string> */
    private function due(): array
    {
        $due = $this->pipelines->run(FindDueSources::class, new DueQuery());
        Assert::isInstanceOf($due, DueSources::class);

        return array_map(static fn (Source $source): string => $source->name->asString(), $due->sources);
    }
}
