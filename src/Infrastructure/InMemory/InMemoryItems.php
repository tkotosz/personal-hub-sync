<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListItems\ReadModel\ItemPage;
use App\Application\ListItems\ReadModel\ListedItems;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Item;
use App\Domain\Items;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;

/**
 * The items in memory: for the application tests. The events a real store announces are only
 * listed (`announced`).
 */
final class InMemoryItems implements Items, ListedItems
{
    /** @var array<string, array{string, Item}> by id: the source's id and the item, oldest first */
    private array $items = [];

    /** @var list<string> the event types the real store would have recorded, with the item's title */
    public array $announced = [];

    public function keepNew(Source $source, IncomingItems $incoming, DateTimeImmutable $at): array
    {
        $new = [];
        foreach (array_reverse($incoming->items) as $incomingItem) {
            if ($this->seen($source->id, $incomingItem->sourceItemId)) {
                if ($source->kind === SourceKind::YouTube) {
                    foreach ($this->of($source->id) as $old) {
                        if ($old->sourceItemId === $incomingItem->sourceItemId) {
                            $this->items[$old->id] = [$source->id, new Item(
                                $old->id,
                                $old->source,
                                $old->sourceItemId,
                                $incomingItem->title,
                                $old->url,
                                $incomingItem->publishedAt,
                                ['baseline' => $old->fields['baseline']] + $incomingItem->fields,
                                $old->firstSeenAt,
                            )];
                        }
                    }
                }
                continue;
            }
            $seenAt = $at->modify('+' . count($new) . ' milliseconds');
            $item = new Item(
                Uuid7::at($seenAt),
                $source->name,
                $incomingItem->sourceItemId,
                $incomingItem->title,
                $incomingItem->url,
                $incomingItem->publishedAt,
                $incomingItem->fields,
                $seenAt,
            );
            $this->items[$item->id] = [$source->id, $item];
            $new[] = $item;
            if (
                $source->announcing && ($source->kind !== SourceKind::YouTube
                    || ($item->fields['baseline'][0] ?? null) === 'no')
            ) {
                $this->announced[] = "sync.item.received $item->title";
            }
        }
        if ($source->kind === SourceKind::YouTube) {
            foreach ($this->of($source->id) as $item) {
                if (
                    $item->firstSeenAt < $at->modify('-28 days')
                    || !isset($incoming->state['sub:' . $item->fields['channelId'][0]])
                ) {
                    unset($this->items[$item->id]);
                }
            }
        } else {
            $this->purge($source, $incoming);
        }

        return $new;
    }

    public function page(
        int $first,
        ?string $afterId,
        ?string $source,
        ?DateTimeImmutable $since,
        ?DateTimeImmutable $publishedSince = null,
        ?string $channel = null,
    ): ItemPage {
        $matching = array_values(array_filter(
            array_reverse(array_column($this->items, 1)),
            static fn (Item $item): bool => ($source === null || $item->source->asString() === $source)
                && ($since === null || $item->firstSeenAt >= $since),
        ));
        if ($publishedSince !== null) {
            $matching = array_values(array_filter(
                $matching,
                static fn (Item $i): bool => $i->publishedAt >= $publishedSince
                    && ($channel === null || ($i->fields['channelId'][0] ?? null) === $channel)
                    && ($since === null || ($i->fields['baseline'][0] ?? null) === 'no'),
            ));
            usort($matching, static fn (Item $a, Item $b): int =>
                ($b->publishedAt <=> $a->publishedAt) ?: strcmp($b->id, $a->id));
            $index = $afterId === null ? -1 : array_search($afterId, array_column($matching, 'id'), true);
            $page = $index === false ? [] : array_slice($matching, $index + 1);
            return new ItemPage(array_slice($page, 0, $first), count($page) > $first, count($matching));
        }
        $page = $afterId === null ? $matching : array_values(array_filter(
            $matching,
            static fn (Item $item): bool => strcmp($item->id, $afterId) < 0,
        ));

        return new ItemPage(array_slice($page, 0, $first), count($page) > $first, count($matching));
    }

    public function item(string $id): ?Item
    {
        return ($this->items[$id] ?? null)[1] ?? null;
    }

    /** @return list<Item> every item kept from the source of this name, oldest first */
    public function all(string $source): array
    {
        return array_values(array_filter(
            array_column($this->items, 1),
            static fn (Item $item): bool => $item->source->asString() === $source,
        ));
    }

    /** Every item kept from the source, forgotten (the source is gone). */
    public function forget(string $sourceId): void
    {
        $this->items = array_filter($this->items, static fn (array $kept): bool => $kept[0] !== $sourceId);
    }

    /** How many items are kept from the source, and when the newest was first seen. */
    public function countOf(string $sourceId): int
    {
        return count($this->of($sourceId));
    }

    public function newestOf(string $sourceId): ?DateTimeImmutable
    {
        $items = $this->of($sourceId);

        return $items === [] ? null : $items[array_key_last($items)]->firstSeenAt;
    }

    /** @return list<Item> oldest first */
    private function of(string $sourceId): array
    {
        return array_values(array_map(
            static fn (array $kept): Item => $kept[1],
            array_filter($this->items, static fn (array $kept): bool => $kept[0] === $sourceId),
        ));
    }

    private function seen(string $sourceId, string $sourceItemId): bool
    {
        foreach ($this->of($sourceId) as $item) {
            if ($item->sourceItemId === $sourceItemId) {
                return true;
            }
        }

        return false;
    }

    /** Only the newest `keep` items of the source stay, and those the source still lists. */
    private function purge(Source $source, IncomingItems $incoming): void
    {
        $listed = array_map(static fn (IncomingItem $item): string => $item->sourceItemId, $incoming->items);
        $newest = array_map(
            static fn (Item $item): string => $item->id,
            array_slice(array_reverse($this->of($source->id)), 0, $source->keep->count()),
        );
        $this->items = array_filter(
            $this->items,
            static fn (array $kept): bool => $kept[0] !== $source->id
                || in_array($kept[1]->id, $newest, true)
                || in_array($kept[1]->sourceItemId, $listed, true),
        );
    }
}
