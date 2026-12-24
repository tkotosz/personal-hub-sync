<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Edition\Embedder;
use App\Domain\Edition\Meaning;

/**
 * The embedder in memory: for the application tests. A text means the subjects it names, one direction each; one that
 * names none means something of its own.
 */
final class InMemoryEmbedder implements Embedder
{
    private const int DIRECTIONS = 64;

    public bool $answers = true;
    /** @var list<string> the subjects it knows, in lowercase */
    public array $subjects = [];
    private int $others = 0;

    public function meanings(array $texts): ?array
    {
        return $this->answers ? array_map($this->meaning(...), $texts) : null;
    }

    private function meaning(string $text): Meaning
    {
        $about = array_keys(array_filter(
            $this->subjects,
            static fn (string $subject): bool => str_contains(mb_strtolower($text), $subject),
        ));
        if ($about === []) {
            $about = [self::DIRECTIONS - 1 - $this->others++ % 32];
        }

        return new Meaning('in-memory', array_map(
            static fn (int $i): float => in_array($i, $about, true) ? 1.0 : 0.0,
            range(0, self::DIRECTIONS - 1),
        ));
    }
}
