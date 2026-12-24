<?php

declare(strict_types=1);

namespace App\Application\AddFeed\Data;

use App\Domain\Edition\Topic;
use App\Domain\ItemLink;

/** The command: a feed to follow, as asked for. */
final readonly class NewFeed
{
    public function __construct(
        public string $name,
        public string $url,
        public ItemLink $itemLink,
        public int $fetchEverySeconds,
        public int $keep,
        public Topic $topic = Topic::None,
    ) {
    }
}
