<?php

declare(strict_types=1);

namespace App\Application\ListEditionDays\Component;

use App\Application\ListEditionDays\Data\DaysQuery;
use App\Application\ListEditionDays\Data\EditionDays;
use App\Domain\Edition\Editions;

/** The latest days. The store can be down: that throws. */
final readonly class FindDays
{
    private const int MOST = 60;

    public function __construct(private Editions $editions)
    {
    }

    public function __invoke(DaysQuery $query): EditionDays
    {
        return new EditionDays($this->editions->days(self::MOST));
    }
}
