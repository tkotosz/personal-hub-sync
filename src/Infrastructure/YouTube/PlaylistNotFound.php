<?php

declare(strict_types=1);

namespace App\Infrastructure\YouTube;

use RuntimeException;

/** YouTube's 404 playlistNotFound: a channel without public videos has no uploads playlist. */
final class PlaylistNotFound extends RuntimeException
{
}
