<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Notices;
use App\Domain\Problem;
use App\Domain\Source;

/** The owner told, in memory: for the application tests (`told`: the source's name and the problem, in order). */
final class InMemoryNotices implements Notices
{
    /** @var list<string> */
    public array $told = [];

    public function tell(Source $source, Problem $problem): void
    {
        $this->told[] = "{$source->name->asString()}: $problem->message";
    }
}
