<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Which of a feed item's fields is its page: its `link` (most feeds), or its `guid` (an Atom
 * entry's id) when the link is something else, such as a torrent site's `.torrent` file. A guid
 * that is no web address falls back to the link.
 */
enum ItemLink: string
{
    case Link = 'link';
    case Guid = 'guid';
}
