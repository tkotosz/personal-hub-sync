<?php

declare(strict_types=1);

namespace App\Domain\Edition;

use DateTimeImmutable;

/** An article a feed brought, as the edition is made of it, with its meaning when the embedder gave one. */
final readonly class Article
{
    /**
     * @param list<string> $categories as its paper filed it
     */
    public function __construct(
        public string $source,
        public Topic $topic,
        public string $title,
        public string $summary,
        public ?string $url,
        public ?DateTimeImmutable $publishedAt,
        public DateTimeImmutable $firstSeenAt,
        public array $categories,
        public ?Meaning $meaning,
    ) {
    }
}
