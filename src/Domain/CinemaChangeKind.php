<?php

declare(strict_types=1);

namespace App\Domain;

/** What happened to a film of the cinema calendar: it is new in it, opens on another day, or opens soon. */
enum CinemaChangeKind: string
{
    case New = 'NEW';
    case Moved = 'MOVED';
    case Opens = 'OPENS';
}
