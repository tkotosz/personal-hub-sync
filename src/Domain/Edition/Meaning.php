<?php

declare(strict_types=1);

namespace App\Domain\Edition;

/** The meaning of a text as a direction: texts that mean about the same point about the same way. */
final readonly class Meaning
{
    /**
     * @param non-empty-string $model what gave it: only meanings of one model can be compared
     * @param non-empty-list<float> $direction
     */
    public function __construct(public string $model, public array $direction)
    {
    }
}
