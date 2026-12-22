<?php

declare(strict_types=1);

namespace App\Infrastructure\Takeout;

use App\Domain\FetchProblem;
use Exception;

/** A call to Google Drive that failed, inside the adapter: it returns the problem. */
final class DriveFailure extends Exception
{
    public function __construct(public readonly FetchProblem $problem)
    {
        parent::__construct($problem->message);
    }
}
