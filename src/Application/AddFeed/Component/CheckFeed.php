<?php

declare(strict_types=1);

namespace App\Application\AddFeed\Component;

use App\Application\AddFeed\Data\CheckedFeed;
use App\Application\AddFeed\Data\NewFeed;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\InvalidFeedUrl;
use App\Domain\InvalidFetchInterval;
use App\Domain\InvalidKeepCount;
use App\Domain\InvalidSourceName;
use App\Domain\KeepCount;
use App\Domain\SourceName;
use Tkotosz\NoThrow\NoThrow;

/** The feed's values checked: all valid, or the first that is not, in the order they are asked for. */
final readonly class CheckFeed
{
    #[NoThrow]
    public function __invoke(
        NewFeed $feed,
    ): CheckedFeed|InvalidSourceName|InvalidFeedUrl|InvalidFetchInterval|InvalidKeepCount {
        $name = SourceName::from($feed->name);
        $url = FeedUrl::from($feed->url);
        $interval = FetchInterval::from($feed->fetchEverySeconds);
        $keep = KeepCount::from($feed->keep);

        return match (true) {
            !$name instanceof SourceName => $name,
            !$url instanceof FeedUrl => $url,
            !$interval instanceof FetchInterval => $interval,
            !$keep instanceof KeepCount => $keep,
            default => new CheckedFeed($name, $url, $feed->itemLink, $interval, $keep, $feed->topic),
        };
    }
}
