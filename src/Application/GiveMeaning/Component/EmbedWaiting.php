<?php

declare(strict_types=1);

namespace App\Application\GiveMeaning\Component;

use App\Application\GiveMeaning\Data\MeaningsGiven;
use App\Application\GiveMeaning\Data\MeaningTurn;
use App\Domain\Edition\Arrivals;
use App\Domain\Edition\EditionDay;
use App\Domain\Edition\Embedder;
use App\Domain\Edition\MeaningState;
use Psr\Clock\ClockInterface;

/** The oldest articles without a meaning, of the edition that is out and the next one. The store can be down: that throws. */
final readonly class EmbedWaiting
{
    /** the embedder takes some 0.15 s a text, and the worker has other work */
    private const int A_TURN = 32;
    private const int AT_ONCE = 16;

    public function __construct(private Arrivals $arrivals, private Embedder $embedder, private ClockInterface $clock)
    {
    }

    public function __invoke(MeaningTurn $turn): MeaningsGiven
    {
        $since = EditionDay::at($this->clock->now())->from();
        $waiting = $this->arrivals->withoutMeaning($since, self::A_TURN + 1);
        $given = 0;
        foreach (array_chunk(array_slice($waiting, 0, self::A_TURN, true), self::AT_ONCE, true) as $texts) {
            $meanings = $this->embedder->meanings(array_values($texts));
            if ($meanings === null) {
                return new MeaningsGiven($given, MeaningState::NoAnswer);
            }
            $this->arrivals->giveMeaning(array_combine(array_keys($texts), $meanings));
            $given += count($texts);
        }

        return new MeaningsGiven(
            $given,
            count($waiting) > self::A_TURN ? MeaningState::Coming : MeaningState::Complete,
        );
    }
}
