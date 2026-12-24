<?php

declare(strict_types=1);

namespace App\Application\AddFeed\Data;

use App\Domain\Edition\Topic;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\ItemLink;
use App\Domain\KeepCount;
use App\Domain\SourceName;
use Tkotosz\NoThrow\NoThrow;

/** A new feed whose every value is valid. */
final readonly class CheckedFeed
{
    #[NoThrow]
    public function __construct(
        public SourceName $name,
        public FeedUrl $url,
        public ItemLink $itemLink,
        public FetchInterval $interval,
        public KeepCount $keep,
        public Topic $topic,
    ) {
    }
}
