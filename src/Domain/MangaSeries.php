<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_replace;

/** A manga (or a novel) as MangaUpdates has it. */
final readonly class MangaSeries
{
    /** @param string $foundAs the one of its titles that the search found it by */
    public function __construct(
        public int $id,
        public string $title,
        public string $foundAs,
        public string $type,
        public ?int $year,
        public string $url,
    ) {
    }

    public function isNovel(): bool
    {
        return str_contains(strtolower($this->type), 'novel');
    }

    /**
     * Whether it has one of these titles. What stands in brackets at the end (`(Novel)`, `(Team Argo)`) tells apart
     * two with the same title and is no part of it.
     *
     * @param list<string> $titles
     */
    public function isCalled(array $titles): bool
    {
        $own = [];
        foreach ([$this->title, $this->foundAs] as $title) {
            $own[] = EvenTitle::of($title);
            $own[] = EvenTitle::of(preg_replace('/\s*\([^()]*\)\s*$/', '', $title));
        }
        $wanted = array_filter(array_map(EvenTitle::of(...), $titles), static fn (string $even): bool => $even !== '');

        return array_intersect($wanted, $own) !== [];
    }
}
