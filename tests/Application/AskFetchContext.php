<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AskFetch\AskFetch;
use App\Application\Shared\ById;
use App\Domain\Source;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the AskFetch use case (features/find_due_sources.feature: a fetch asked for). */
final class AskFetchContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly InMemorySources $sources)
    {
    }

    #[When('the owner asks to fetch :name')]
    public function theOwnerAsksToFetch(string $name): void
    {
        $asked = $this->pipelines->run(AskFetch::class, new ById(Named::source($this->sources, $name)->id));
        Assert::isInstanceOf($asked, Source::class);
        Assert::true($asked->fetchAsked);
    }
}
