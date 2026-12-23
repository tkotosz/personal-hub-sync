<?php

declare(strict_types=1);

namespace App\Application\ShowTeletalDish\Component;

use App\Application\ShowTeletalDish\Data\DishQuery;
use App\Domain\FetchProblem;
use App\Domain\Teletal;
use App\Domain\TeletalDetails;
use App\Domain\TeletalDishNotFound;
use App\Domain\TeletalStore;
use App\Domain\TeletalWeek;

/**
 * The details kept, or those Teletál gives now, which are kept then. Teletál is asked only for a dish that is on a menu
 * kept, and for one at a time. A problem is not kept: the next one who asks tries again. The store can be down: that
 * throws.
 */
final readonly class FindDetails
{
    public function __construct(private Teletal $teletal, private TeletalStore $store)
    {
    }

    public function __invoke(DishQuery $query): TeletalDetails|FetchProblem|TeletalDishNotFound
    {
        $week = TeletalWeek::parse($query->week);
        if ($week === null || $this->store->menu($week)?->has($query->day, $query->code) !== true) {
            return new TeletalDishNotFound();
        }

        return $this->store->details($week, $query->day, $query->code)
            ?? $this->store->oneAtATime(fn (): TeletalDetails|FetchProblem => $this->ask($week, $query));
    }

    private function ask(TeletalWeek $week, DishQuery $query): TeletalDetails|FetchProblem
    {
        // another request may have asked for it while this one waited
        $kept = $this->store->details($week, $query->day, $query->code);
        if ($kept !== null) {
            return $kept;
        }
        $details = $this->teletal->details($week, $query->day, $query->code);
        if ($details instanceof TeletalDetails) {
            $this->store->keepDetails($week, $query->day, $query->code, $details);
        }

        return $details;
    }
}
