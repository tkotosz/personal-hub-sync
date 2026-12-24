<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Edition\Arrivals;
use App\Domain\Edition\Article;
use App\Domain\Edition\Meaning;
use App\Domain\Edition\Topic;
use App\Domain\Edition\Video;
use App\Domain\Item;
use App\Domain\Source;
use App\Domain\SourceKind;
use DateTimeImmutable;

/** What came, from the items and sources in memory: for the application tests. */
final class InMemoryArrivals implements Arrivals
{
    /** @var array<string, Meaning> */
    private array $meanings = [];

    public function __construct(private readonly InMemorySources $sources, private readonly InMemoryItems $items)
    {
    }

    public function articles(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $articles = [];
        foreach ($this->ofFeeds($from) as [$source, $item]) {
            if ($item->firstSeenAt < $until) {
                $articles[] = new Article(
                    $source->name->asString(),
                    $source->topic,
                    $item->title,
                    $item->fields['summary'][0] ?? '',
                    $item->url,
                    $item->publishedAt,
                    $item->firstSeenAt,
                    $item->fields['category'] ?? [],
                    $this->meanings[$item->id] ?? null,
                );
            }
        }

        return $articles;
    }

    public function videos(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $all = $this->items->all('youtube');
        $uploads = array_count_values(array_map(
            static fn (Item $item): string => $item->fields['channelId'][0] ?? '',
            $all,
        ));
        $videos = [];
        foreach ($all as $item) {
            $channel = $item->fields['channelId'][0] ?? '';
            if (
                $item->firstSeenAt >= $from && $item->firstSeenAt < $until
                && ($item->fields['baseline'][0] ?? null) === 'no'
            ) {
                $videos[] = new Video(
                    $channel,
                    $item->fields['channel'][0] ?? 'YouTube',
                    $item->title,
                    'https://www.youtube.com/watch?v=' . rawurlencode($item->sourceItemId),
                    $item->publishedAt,
                    $uploads[$channel],
                );
            }
        }

        return $videos;
    }

    public function withoutMeaning(DateTimeImmutable $since, int $most): array
    {
        $texts = [];
        foreach ($this->ofFeeds($since) as [, $item]) {
            if (!isset($this->meanings[$item->id]) && count($texts) < $most) {
                $texts[$item->id] = $item->title . '. ' . mb_substr($item->fields['summary'][0] ?? '', 0, 300);
            }
        }

        return $texts;
    }

    public function giveMeaning(array $meanings): void
    {
        foreach ($meanings as $id => $meaning) {
            if ($this->items->item($id) !== null) {
                $this->meanings[$id] = $meaning;
            }
        }
    }

    /** @return list<array{Source, Item}> by the item's id */
    private function ofFeeds(DateTimeImmutable $since): array
    {
        $found = [];
        foreach ($this->sources->all() as $source) {
            if ($source->kind !== SourceKind::Feed || $source->topic === Topic::None) {
                continue;
            }
            foreach ($this->items->all($source->name->asString()) as $item) {
                if ($item->firstSeenAt >= $since) {
                    $found[$item->id] = [$source, $item];
                }
            }
        }
        ksort($found);

        return array_values($found);
    }
}
