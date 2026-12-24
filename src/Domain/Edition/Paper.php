<?php

declare(strict_types=1);

namespace App\Domain\Edition;

/** Another paper's article about the same story. */
final readonly class Paper
{
    public function __construct(public string $source, public string $title, public string $url)
    {
    }
}
