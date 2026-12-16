<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Item;
use DateTimeImmutable;
use DateTimeZone;
use stdClass;

/**
 * The data of a `sync.item.received` event (the README's "Events"): the item's id in the hub, its
 * source's name, the source's id for it, its title, link and publishing time, and the source's
 * other fields by name, each a list of texts.
 */
final readonly class ItemReceived
{
    /** @return array<string, mixed> */
    public static function data(Item $item): array
    {
        return [
            'id' => $item->id,
            'source' => $item->source->asString(),
            'sourceItemId' => $item->sourceItemId,
            'title' => $item->title,
            'url' => $item->url,
            'publishedAt' => $item->publishedAt === null ? null : self::time($item->publishedAt),
            'fields' => $item->fields === [] ? new stdClass() : $item->fields,
        ];
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
