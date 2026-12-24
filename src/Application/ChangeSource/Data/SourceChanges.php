<?php

declare(strict_types=1);

namespace App\Application\ChangeSource\Data;

use App\Domain\Edition\Topic;
use App\Domain\ItemLink;

/** The command: a source's settings to change, as asked for; null leaves a setting as it is. */
final readonly class SourceChanges
{
    public function __construct(
        public string $id,
        public ?bool $enabled = null,
        public ?int $fetchEverySeconds = null,
        public ?int $keep = null,
        public ?string $feedUrl = null,
        public ?ItemLink $itemLink = null,
        public ?Topic $topic = null,
    ) {
    }
}
