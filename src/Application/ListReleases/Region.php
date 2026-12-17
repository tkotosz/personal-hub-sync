<?php

declare(strict_types=1);

namespace App\Application\ListReleases;

final readonly class Region
{
    public function __construct(public string $country)
    {
    }
}
