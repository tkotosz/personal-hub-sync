<?php

declare(strict_types=1);

namespace App\Infrastructure\Cinema;

use RuntimeException;

/** The schedule's spreadsheet is not as expected; the message says where, for the owner. Caught in `ScheduleSheet`. */
final class UnexpectedSheet extends RuntimeException
{
}
