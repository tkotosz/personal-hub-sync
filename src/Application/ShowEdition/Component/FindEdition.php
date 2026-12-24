<?php

declare(strict_types=1);

namespace App\Application\ShowEdition\Component;

use App\Application\ShowEdition\Data\EditionQuery;
use App\Application\ShowEdition\Error\EditionNotFound;
use App\Domain\Edition\Editions;
use App\Domain\Edition\KeptEdition;

/** The edition found. The store can be down: that throws. */
final readonly class FindEdition
{
    public function __construct(private Editions $editions)
    {
    }

    public function __invoke(EditionQuery $query): KeptEdition|EditionNotFound
    {
        return $this->editions->find($query->day) ?? new EditionNotFound($query->day);
    }
}
