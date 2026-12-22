<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Announcements;
use App\Domain\Problem;
use App\Domain\Source;

/** What the hub is told of the sources' fetching, in memory: for the application tests (`made`, in order). */
final class InMemoryAnnouncements implements Announcements
{
    /** @var list<string> */
    public array $made = [];

    public function failed(Source $source, Problem $problem): void
    {
        $this->made[] = "{$source->name->asString()} failed";
    }

    public function recovered(Source $source): void
    {
        $this->made[] = "{$source->name->asString()} recovered";
    }
}
