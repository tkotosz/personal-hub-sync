<?php

declare(strict_types=1);

namespace App\Domain\Edition;

use DateTimeImmutable;

/** A story as the edition prints it: one article, video or film, and the other papers that wrote about it. */
final readonly class Headline
{
    /**
     * @param string $source the paper, the channel; empty for a film
     * @param string|null $url null when it has no page (a film neither IMDb nor TMDB has)
     * @param list<Paper> $papers
     */
    public function __construct(
        public Section $section,
        public string $title,
        public string $summary,
        public string $source,
        public ?string $url,
        public ?DateTimeImmutable $publishedAt,
        public array $papers = [],
    ) {
    }
}
