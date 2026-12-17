<?php

declare(strict_types=1);

namespace App\Domain;

/** Movie and series releases, newest first. Only the details page can leave the adapter. */
interface NCore
{
    public function latest(): IncomingItems|FetchProblem;
}
