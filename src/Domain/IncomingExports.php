<?php

declare(strict_types=1);

namespace App\Domain;

/** What a fetch of an export source brought: the exports made (none when nothing changed), and what to remember. */
final readonly class IncomingExports
{
    /**
     * @param list<IncomingExport> $exports
     * @param array<string, string|int> $state
     */
    public function __construct(public array $exports, public array $state)
    {
    }
}
