<?php

declare(strict_types=1);

namespace App\Domain;

use Normalizer;

use function Safe\preg_replace;

/** A movie's title without what sites write differently: accents, capitals, punctuation, `&` for `and`. */
final readonly class EvenTitle
{
    /** Two titles are the same when this is; empty for a title without a Latin letter or digit. */
    public static function of(string $title): string
    {
        $plain = Normalizer::normalize(str_replace('&', ' and ', $title), Normalizer::FORM_KD);

        return preg_replace('/[^a-z0-9]/', '', strtolower(is_string($plain) ? $plain : $title));
    }
}
