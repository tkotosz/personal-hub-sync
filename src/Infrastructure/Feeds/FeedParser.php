<?php

declare(strict_types=1);

namespace App\Infrastructure\Feeds;

use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\ItemLink;
use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Exception;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * A feed's text made into items: RSS 2.0 (`rss/channel/item`), RSS 1.0 (`rdf:RDF/item`) and Atom
 * (`feed/entry`), namespaces ignored. Per item: the source's id (guid, Atom id or rdf:about; else
 * the link; else a hash of the title and date), the title, its page (its link; or its guid or
 * Atom id when asked, and that is a web address), the publishing time, and the
 * fields `author`, `category` and `summary` (text without markup, at most 500 characters). At
 * most 500 items, as the feed lists them. No entity is expanded and nothing is loaded from the
 * network while parsing.
 */
final readonly class FeedParser
{
    public const int MAX_ITEMS = 500;
    private const int MAX_ID = 500;
    private const int MAX_TITLE = 500;
    private const int MAX_SUMMARY = 500;

    /** The items, or null when the text is no feed. */
    public function parse(string $xml, ItemLink $itemLink): ?IncomingItems
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = trim($xml) !== '' && $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $root = $document->documentElement;
        if (!$loaded || $root === null) {
            return null;
        }
        $xpath = new DOMXPath($document);
        $entries = match ($root->localName) {
            'rss' => $xpath->query("*[local-name()='channel']/*[local-name()='item']", $root),
            'RDF' => $xpath->query("*[local-name()='item']", $root),
            'feed' => $xpath->query("*[local-name()='entry']", $root),
            default => false,
        };
        if ($entries === false) {
            return null;
        }
        $items = [];
        foreach ($entries as $entry) {
            if ($entry instanceof DOMElement) {
                $items[] = $root->localName === 'feed'
                    ? self::atomEntry($entry, $itemLink)
                    : self::rssItem($entry, $itemLink);
            }
            if (count($items) === self::MAX_ITEMS) {
                break;
            }
        }

        return new IncomingItems($items);
    }

    private static function rssItem(DOMElement $item, ItemLink $itemLink): IncomingItem
    {
        $link = self::text($item, 'link');
        $published = self::time(self::text($item, 'pubDate') ?? self::text($item, 'date'));
        $title = self::plain(self::text($item, 'title') ?? '', self::MAX_TITLE);
        $guid = self::text($item, 'guid');
        $id = $guid ?? self::attribute($item, 'about') ?? $link;

        return new IncomingItem(
            self::id($id, $title, $published),
            $title,
            self::page($link, $guid, $itemLink),
            $published,
            self::fields(
                [...self::texts($item, 'author'), ...self::texts($item, 'creator')],
                self::texts($item, 'category'),
                self::text($item, 'description') ?? self::text($item, 'encoded'),
            ),
        );
    }

    private static function atomEntry(DOMElement $entry, ItemLink $itemLink): IncomingItem
    {
        $link = self::atomLink($entry);
        $id = self::text($entry, 'id');
        $published = self::time(self::text($entry, 'published') ?? self::text($entry, 'updated'));
        $title = self::plain(self::text($entry, 'title') ?? '', self::MAX_TITLE);
        $authors = [];
        foreach (self::children($entry, 'author') as $author) {
            $name = self::text($author, 'name');
            if ($name !== null) {
                $authors[] = $name;
            }
        }
        $categories = [];
        foreach (self::children($entry, 'category') as $category) {
            $term = $category->getAttribute('label') ?: $category->getAttribute('term');
            if (trim($term) !== '') {
                $categories[] = trim($term);
            }
        }

        return new IncomingItem(
            self::id($id ?? $link, $title, $published),
            $title,
            self::page($link, $id, $itemLink),
            $published,
            self::fields($authors, $categories, self::text($entry, 'summary') ?? self::text($entry, 'content')),
        );
    }

    /** The entry's page: its link marked `alternate`, or one without `rel`. */
    private static function atomLink(DOMElement $entry): ?string
    {
        foreach (self::children($entry, 'link') as $link) {
            $rel = $link->getAttribute('rel');
            if (($rel === '' || $rel === 'alternate') && trim($link->getAttribute('href')) !== '') {
                return trim($link->getAttribute('href'));
            }
        }

        return null;
    }

    /**
     * @param list<string> $authors
     * @param list<string> $categories
     * @return array<string, list<string>>
     */
    private static function fields(array $authors, array $categories, ?string $summary): array
    {
        $summary = $summary === null ? '' : self::plain($summary, self::MAX_SUMMARY);
        $authors = array_values(array_unique(array_filter(array_map(
            static fn (string $author): string => self::plain($author, 200),
            $authors,
        ), static fn (string $author): bool => $author !== '')));
        $categories = array_values(array_unique(array_filter(array_map(
            static fn (string $category): string => self::plain($category, 200),
            $categories,
        ), static fn (string $category): bool => $category !== '')));

        return array_filter(
            ['author' => $authors, 'category' => $categories, 'summary' => $summary === '' ? [] : [$summary]],
            static fn (array $values): bool => $values !== [],
        );
    }

    /** @return non-empty-string the source's id; a hash where it has none, or one too long */
    private static function id(?string $id, string $title, ?DateTimeImmutable $published): string
    {
        $id = $id === null ? '' : trim($id);
        if ($id === '') {
            return 'sha1:' . sha1($title . '|' . ($published?->format(DATE_ATOM) ?? ''));
        }

        return strlen($id) > self::MAX_ID ? 'sha1:' . sha1($id) : $id;
    }

    /** The item's page: its link, or its guid when asked and that is a web address. */
    private static function page(?string $link, ?string $guid, ItemLink $itemLink): ?string
    {
        return ($itemLink === ItemLink::Guid ? self::url($guid) : null) ?? self::url($link);
    }

    private static function url(?string $link): ?string
    {
        $link = $link === null ? '' : trim($link);

        return preg_match('~^https?://\S+$~i', $link) === 1 ? $link : null;
    }

    /** The text without markup or entities, its white space made single spaces, cut at `$max` characters. */
    private static function plain(string $text, int $max): string
    {
        $plain = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = trim(preg_replace('/\s+/u', ' ', $plain));

        return mb_strlen($plain) > $max ? rtrim(mb_substr($plain, 0, $max - 1)) . '…' : $plain;
    }

    private static function time(?string $text): ?DateTimeImmutable
    {
        if ($text === null || trim($text) === '') {
            return null;
        }
        try {
            return new SafeDateTimeImmutable(trim($text))->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }

    /** The first child of that local name's text, trimmed; null when there is none or it is empty. */
    private static function text(DOMElement $parent, string $name): ?string
    {
        $texts = self::texts($parent, $name);

        return $texts[0] ?? null;
    }

    /** @return list<string> the texts of the children of that local name, trimmed, the empty ones left out */
    private static function texts(DOMElement $parent, string $name): array
    {
        $texts = [];
        foreach (self::children($parent, $name) as $child) {
            $text = trim($child->textContent);
            if ($text !== '') {
                $texts[] = $text;
            }
        }

        return $texts;
    }

    private static function attribute(DOMElement $element, string $localName): ?string
    {
        foreach ($element->attributes ?? [] as $attribute) {
            if ($attribute->localName === $localName) {
                $value = trim((string) $attribute->nodeValue);

                return $value === '' ? null : $value;
            }
        }

        return null;
    }

    /** @return list<DOMElement> */
    private static function children(DOMElement $parent, string $localName): array
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $localName) {
                $children[] = $child;
            }
        }

        return $children;
    }
}
