<?php

declare(strict_types=1);

namespace App\Application\ChangeSource\Component;

use App\Application\ChangeSource\Data\CheckedChanges;
use App\Application\ChangeSource\Data\SourceChanges;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\InvalidFeedUrl;
use App\Domain\InvalidFetchInterval;
use App\Domain\InvalidKeepCount;
use App\Domain\KeepCount;
use Tkotosz\NoThrow\NoThrow;

/** The values to change checked: all valid, or the first that is not. */
final readonly class CheckChanges
{
    #[NoThrow]
    public function __invoke(
        SourceChanges $changes,
    ): CheckedChanges|InvalidFetchInterval|InvalidKeepCount|InvalidFeedUrl {
        $interval = $changes->fetchEverySeconds === null ? null : FetchInterval::from($changes->fetchEverySeconds);
        $keep = $changes->keep === null ? null : KeepCount::from($changes->keep);
        $url = $changes->feedUrl === null ? null : FeedUrl::from($changes->feedUrl);

        return match (true) {
            $interval instanceof InvalidFetchInterval => $interval,
            $keep instanceof InvalidKeepCount => $keep,
            $url instanceof InvalidFeedUrl => $url,
            default => new CheckedChanges(
                $changes->id,
                $changes->enabled,
                $interval,
                $keep,
                $url,
                $changes->itemLink,
                $changes->topic,
            ),
        };
    }
}
