<?php

declare(strict_types=1);

namespace App\Domain;

interface YouTube
{
    public const string SOURCE_ID = '01a28000-0000-7000-8000-000000000008';

    public function uploads(Source $source): IncomingItems|FetchProblem;
}
