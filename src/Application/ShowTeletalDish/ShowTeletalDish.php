<?php

declare(strict_types=1);

namespace App\Application\ShowTeletalDish;

use App\Application\ShowTeletalDish\Component\FindDetails;
use App\Application\ShowTeletalDish\Data\DishQuery;
use App\Domain\FetchProblem;
use App\Domain\TeletalDetails;
use App\Domain\TeletalDishNotFound;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the details of one dish on Teletál's menu, asked of Teletál once and kept. */
final readonly class ShowTeletalDish
{
    /** @return Pipeline<DishQuery, TeletalDetails|FetchProblem, TeletalDishNotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DishQuery::class, 'Teletál dish')->pipe(FindDetails::class);
    }
}
