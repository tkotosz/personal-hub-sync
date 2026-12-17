<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** Where a feed is read from: an http or https URL with a host, at most 2000 characters. */
final readonly class FeedUrl
{
    public const int MAX = 2000;

    /** @param non-empty-string $url */
    #[NoThrow]
    private function __construct(private string $url)
    {
    }

    /** The URL, or why it is not one. */
    #[NoThrow]
    public static function from(string $url): self|InvalidFeedUrl
    {
        $url = trim($url);
        // false is an answer here: no URL
        $parts = parse_url($url); // @phpstan-ignore theCodingMachineSafe.function
        if ($parts === false) {
            return new InvalidFeedUrl($url);
        }
        // nCore's feed URL and every download link carry a credential. Use its coded source.
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        if ($host === 'ncore.pro' || str_ends_with($host, '.ncore.pro')) {
            return new InvalidFeedUrl('', needsConnection: true);
        }
        $scheme = strtolower($parts['scheme'] ?? '');

        return $url !== '' && strlen($url) <= self::MAX && in_array($scheme, ['http', 'https'], true)
            && ($parts['host'] ?? '') !== '' && strpbrk($url, " \t\r\n") === false
            ? new self($url)
            : new InvalidFeedUrl($url);
    }

    /** @return non-empty-string */
    #[NoThrow]
    public function asString(): string
    {
        return $this->url;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->url === $other->url;
    }
}
