<?php

declare(strict_types=1);

namespace App\Domain;

interface Goodreads
{
    public const string SOURCE_ID = '01a28000-0000-7000-8000-000000000007';

    public function library(Source $source): IncomingExports|FetchProblem;
}
