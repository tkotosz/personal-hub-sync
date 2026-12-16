<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * An item as a source gives it: the source's own id for it, its title and link, when it was
 * published (when the source says), and the source's other fields by name (a feed's author,
 * categories and summary), each a list of texts.
 */
final readonly class IncomingItem
{
    /**
     * @param non-empty-string $sourceItemId
     * @param array<string, list<string>> $fields
     */
    public function __construct(
        public string $sourceItemId,
        public string $title,
        public ?string $url,
        public ?DateTimeImmutable $publishedAt,
        public array $fields = [],
    ) {
    }
}
