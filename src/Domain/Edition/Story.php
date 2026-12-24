<?php

declare(strict_types=1);

namespace App\Domain\Edition;

/** A headline of an edition that was kept, and what the owner did with it (null: nothing yet). */
final readonly class Story
{
    /** @param non-empty-string $id */
    public function __construct(
        public string $id,
        public string $day,
        public Headline $headline,
        public ?Choice $choice = null,
    ) {
    }

    public function chosen(?Choice $choice): self
    {
        return new self($this->id, $this->day, $this->headline, $choice);
    }
}
