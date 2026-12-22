<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * An export a source gave: which (`ratings`), its content (a CSV), and how many rows it holds. One that
 * is in the hub's files already (a Takeout) names its place there and has no content.
 */
final readonly class IncomingExport
{
    /** @param non-empty-string $name */
    public function __construct(
        public string $name,
        public string $content,
        public int $rows,
        public bool $changed = true,
        public ?SavedFile $file = null,
    ) {
    }
}
