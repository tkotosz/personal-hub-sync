<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** What the source `nyaa` brought in, read from the items kept: nyaa itself is not asked. */
interface AnimeUploads
{
    /** the owner's feed of nyaa.si */
    public const string SOURCE = 'nyaa';

    /**
     * The episodes and movies among the items kept, oldest first.
     *
     * @return list<AnimeUpload>
     * @throws RuntimeException the store is down
     */
    public function kept(): array;
}
