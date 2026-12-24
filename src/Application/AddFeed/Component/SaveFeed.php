<?php

declare(strict_types=1);

namespace App\Application\AddFeed\Component;

use App\Application\AddFeed\Data\CheckedFeed;
use App\Domain\Source;
use App\Domain\SourceNameTaken;
use App\Domain\Sources;
use Psr\Clock\ClockInterface;

/** The feed kept, unless its name is taken. The store can be down: that throws. */
final readonly class SaveFeed
{
    public function __construct(private Sources $sources, private ClockInterface $clock)
    {
    }

    public function __invoke(CheckedFeed $feed): Source|SourceNameTaken
    {
        if ($this->sources->named($feed->name) !== null) {
            return new SourceNameTaken($feed->name);
        }

        return $this->sources->addFeed(
            $feed->name,
            $feed->url,
            $feed->itemLink,
            $feed->interval,
            $feed->keep,
            $this->clock->now(),
            $feed->topic,
        );
    }
}
