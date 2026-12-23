<?php

declare(strict_types=1);

namespace App\Infrastructure\Teletal;

use RuntimeException;

/** The menu's spreadsheet is not as expected; the message says where, for the owner. Caught in `MenuSheet`. */
final class UnexpectedMenu extends RuntimeException
{
}
