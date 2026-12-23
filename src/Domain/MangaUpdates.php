<?php

declare(strict_types=1);

namespace App\Domain;

/** MangaUpdates, where readers note which chapters came out in English. What goes wrong is a problem returned. */
interface MangaUpdates
{
    /** @return list<MangaSeries>|FetchProblem what it finds for this title, the best first */
    public function search(string $title): array|FetchProblem;

    /** @return list<MangaRelease>|FetchProblem the latest releases of the series, about 40 */
    public function releases(int $seriesId): array|FetchProblem;
}
