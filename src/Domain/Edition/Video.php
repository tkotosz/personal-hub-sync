<?php

declare(strict_types=1);

namespace App\Domain\Edition;

use DateTimeImmutable;

/** A new video of a channel the owner follows, and how many the channel uploaded lately (it among them). */
final readonly class Video
{
    public function __construct(
        public string $channelId,
        public string $channel,
        public string $title,
        public string $url,
        public ?DateTimeImmutable $publishedAt,
        public int $uploadsLately,
    ) {
    }
}
