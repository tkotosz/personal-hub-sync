<?php

declare(strict_types=1);

namespace App\Domain;

interface Tmdb
{
    public const string SOURCE_ID = '01a28000-0000-7000-8000-000000000006';

    /** Called under the worker's source lock. */
    public function refresh(): ?FetchProblem;

    public function calendar(string $region): Calendar;
}
