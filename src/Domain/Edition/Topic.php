<?php

declare(strict_types=1);

namespace App\Domain\Edition;

/** What a feed writes about: which part of the morning edition its articles are for. With `None` it has no part in it. */
enum Topic: string
{
    case Hungary = 'hungary';
    case World = 'world';
    case Tech = 'tech';
    case Interests = 'interests';
    case None = 'none';
}
