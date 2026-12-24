<?php

declare(strict_types=1);

namespace App\Application\MakeEdition\Component;

use App\Application\MakeEdition\Data\DueEdition;
use App\Application\MakeEdition\Data\EditionTurn;
use App\Application\MakeEdition\Error\NothingDue;
use App\Domain\Edition\EditionDay;
use App\Domain\Edition\Editions;
use App\Domain\Edition\MeaningState;
use Psr\Clock\ClockInterface;

/**
 * Whether the day's edition is still to be made. It waits for the articles' meanings while they are coming, and ten
 * minutes for an embedder that does not answer. The store can be down: that throws.
 */
final readonly class CheckDue
{
    private const string PATIENCE = '+10 minutes';

    public function __construct(private Editions $editions, private ClockInterface $clock)
    {
    }

    public function __invoke(EditionTurn $turn): DueEdition|NothingDue
    {
        $now = $this->clock->now();
        $day = EditionDay::at($now);
        $waits = match ($turn->meanings) {
            MeaningState::Complete => false,
            MeaningState::Coming => true,
            MeaningState::NoAnswer => $now < $day->until()->modify(self::PATIENCE),
        };

        return $waits || $this->editions->has($day->asString()) ? new NothingDue() : new DueEdition($day, $now);
    }
}
