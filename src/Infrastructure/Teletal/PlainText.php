<?php

declare(strict_types=1);

namespace App\Infrastructure\Teletal;

use Normalizer;

use function Safe\preg_replace;

/** Teletál's Hungarian texts made comparable: words are looked for without accents and capitals. */
final readonly class PlainText
{
    /** A text on one line, its spaces (also the ones that don't break) made single. */
    public static function oneLine(string $text): string
    {
        return trim(preg_replace('/[\s\x{a0}]+/u', ' ', $text));
    }

    /** Lowercase, without accents. */
    public static function plain(string $text): string
    {
        $apart = Normalizer::normalize($text, Normalizer::FORM_D);

        return mb_strtolower(preg_replace('/\p{Mn}/u', '', is_string($apart) ? $apart : $text));
    }

    /** Only the letters a to z: "Kén-dioxid" is "kendioxid". */
    public static function letters(string $text): string
    {
        return preg_replace('/[^a-z]/', '', self::plain($text));
    }
}
