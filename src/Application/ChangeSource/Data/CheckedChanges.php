<?php

declare(strict_types=1);

namespace App\Application\ChangeSource\Data;

use App\Domain\Edition\Topic;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\ItemLink;
use App\Domain\KeepCount;
use Tkotosz\NoThrow\NoThrow;

/** Changes whose every value is valid; null leaves a setting as it is. */
final readonly class CheckedChanges
{
    #[NoThrow]
    public function __construct(
        public string $id,
        public ?bool $enabled,
        public ?FetchInterval $interval,
        public ?KeepCount $keep,
        public ?FeedUrl $feedUrl,
        public ?ItemLink $itemLink,
        public ?Topic $topic,
    ) {
    }
}
