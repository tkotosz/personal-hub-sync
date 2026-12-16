<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\DeleteFeed\DeleteFeed;
use App\Application\Shared\ById;
use App\Infrastructure\InMemory\InMemorySources;
use App\Tests\Support\Named;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;

/** The steps of the DeleteFeed use case (features/delete_feed.feature). */
final class DeleteFeedContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySources $sources,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner deletes the feed :name')]
    public function theOwnerDeletesTheFeed(string $name): void
    {
        $this->lastResult->value = $this->pipelines->run(
            DeleteFeed::class,
            new ById(Named::source($this->sources, $name)->id),
        );
    }

    #[When('the owner deletes a feed that is not followed')]
    public function theOwnerDeletesAFeedThatIsNotFollowed(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            DeleteFeed::class,
            new ById('01a27107-0000-7000-8000-000000000000'),
        );
    }
}
