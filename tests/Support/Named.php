<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Source;
use App\Domain\SourceName;
use App\Infrastructure\InMemory\InMemorySources;
use LogicException;
use Webmozart\Assert\Assert;

/** What the scenarios name in words, made into the service's values: a source by its name, items by their titles. */
final readonly class Named
{
    public static function source(InMemorySources $sources, string $name): Source
    {
        $sourceName = SourceName::from($name);
        Assert::isInstanceOf($sourceName, SourceName::class, "$name is no source's name");

        return $sources->named($sourceName) ?? throw new LogicException("No source $name: add it first");
    }

    /** @return list<string> "C, B, A" as its titles */
    public static function titles(string $titles): array
    {
        return array_values(array_filter(
            array_map(trim(...), explode(',', $titles)),
            static fn (string $title): bool => $title !== '',
        ));
    }

    /** "C, B, A" as a feed lists them: each title its own id, with a link of its own. */
    public static function feed(string $titles): IncomingItems
    {
        return new IncomingItems(array_map(
            static fn (string $title): IncomingItem => new IncomingItem(
                $title !== '' ? $title : throw new LogicException('An item has a title'),
                $title,
                'https://news.example/' . rawurlencode($title),
                null,
            ),
            self::titles($titles),
        ));
    }
}
