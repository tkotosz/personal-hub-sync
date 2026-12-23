<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/** No such dish is on the menu of that week and day, or there is no menu of that week. */
final readonly class TeletalDishNotFound implements DomainError
{
}
