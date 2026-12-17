<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\FetchProblem;
use App\Domain\IncomingItems;
use App\Domain\NCore;

final class InMemoryNCore implements NCore
{
    public IncomingItems|FetchProblem $answer;

    public function latest(): IncomingItems|FetchProblem
    {
        return $this->answer ?? new IncomingItems([]);
    }
}
