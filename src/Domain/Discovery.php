<?php

declare(strict_types=1);

namespace App\Domain;

interface Discovery
{
    /** Stage and compare inside the discovery worker's transaction. */
    public function scan(Source $source): IncomingItems|FetchProblem;
}
