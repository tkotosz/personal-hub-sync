<?php

declare(strict_types=1);

namespace App\Application\FetchSource\Component;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\Data\Read;
use App\Domain\FetchProblem;
use App\Domain\Items;
use App\Domain\Problem;
use App\Domain\Sources;
use Psr\Clock\ClockInterface;

/**
 * What came kept (the new items, announced when the source is announcing) and the source's status
 * saved: a fetch that worked, or its problem. The store can be down: that throws.
 */
final readonly class KeepWhatCame
{
    public function __construct(private Sources $sources, private Items $items, private ClockInterface $clock)
    {
    }

    public function __invoke(Read $read): Fetched
    {
        $now = $this->clock->now();
        if ($read->outcome instanceof FetchProblem) {
            $problem = new Problem($now, $read->outcome->message, $read->outcome->whatToDo);
            $source = $read->source->failed($problem);
            $this->sources->save($source);

            return new Fetched($source, [], false, $problem);
        }
        $new = $this->items->keepNew($read->source, $read->outcome, $now);
        $source = $read->source->fetched($now);
        $this->sources->save($source);

        return new Fetched($source, $new, $read->source->announcing);
    }
}
