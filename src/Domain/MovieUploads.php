<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** What the source `ncore` brought in, read from the items kept: nCore itself is not asked. */
interface MovieUploads
{
    public const string SOURCE = 'ncore';

    /**
     * The movies in Hungarian HD among the items kept, oldest first.
     *
     * @return list<MovieUpload>
     * @throws RuntimeException the store is down
     */
    public function kept(): array;
}
