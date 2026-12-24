<?php

declare(strict_types=1);

namespace App\Domain\Edition;

/**
 * Finds the articles that tell the same story. Two do when their meanings point the same way, once what all of the
 * day's articles have in common is taken off: without that, every news article is like every other. Whole groups are
 * compared, by the average over their articles, so a story does not drift into the next one article by article.
 */
final readonly class SameStory
{
    /** measured on a day of 394 articles from 16 papers (personal-hub plans, 2026-12-24) */
    private const float ALIKE = 0.6;

    /**
     * @param list<Article> $articles
     * @return list<non-empty-list<Article>> every article in one group, the groups by their first article
     */
    public static function group(array $articles): array
    {
        $alike = self::alikeness($articles);
        $groups = [];
        foreach (self::connected(count($articles), $alike) as $members) {
            foreach (self::joined($members, $alike) as $group) {
                $groups[$group[0]] = array_map(static fn (int $i): Article => $articles[$i], $group);
            }
        }
        ksort($groups);

        return array_values($groups);
    }

    /**
     * How alike two articles are, for every pair where it is above zero.
     *
     * @param list<Article> $articles
     * @return array<int, array<int, float>> both ways
     */
    private static function alikeness(array $articles): array
    {
        $directions = self::directions($articles);
        $titles = array_map(static fn (Article $one): string => mb_strtolower(trim($one->title)), $articles);
        $alike = [];
        foreach ($articles as $i => $article) {
            for ($j = 0; $j < $i; ++$j) {
                $value = $titles[$i] === $titles[$j] ? 1.0 : 0.0;
                if ($value === 0.0 && isset($directions[$i], $directions[$j])) {
                    $other = $directions[$j];
                    foreach ($directions[$i] as $k => $number) {
                        $value += $number * ($other[$k] ?? 0.0);
                    }
                }
                if ($value > 0.0) {
                    $alike[$i][$j] = $alike[$j][$i] = $value;
                }
            }
        }

        return $alike;
    }

    /**
     * The articles' meanings less their average, each of length one. Only those of the model most of them have.
     *
     * @param list<Article> $articles
     * @return array<int, list<float>> by the article's place
     */
    private static function directions(array $articles): array
    {
        $byModel = [];
        foreach ($articles as $i => $article) {
            if ($article->meaning !== null) {
                $byModel[$article->meaning->model][$i] = $article->meaning->direction;
            }
        }
        usort($byModel, static fn (array $a, array $b): int => count($b) <=> count($a));
        $directions = $byModel[0] ?? [];
        $sum = [];
        foreach ($directions as $direction) {
            foreach ($direction as $k => $number) {
                $sum[$k] = ($sum[$k] ?? 0.0) + $number;
            }
        }
        $count = count($directions);

        return array_map(static function (array $direction) use ($sum, $count): array {
            $length = 0.0;
            foreach ($direction as $k => $number) {
                $direction[$k] = $number - ($sum[$k] ?? 0.0) / $count;
                $length += $direction[$k] ** 2;
            }
            $length = sqrt($length);

            return $length < 1e-9 ? [] : array_map(static fn (float $number): float => $number / $length, $direction);
        }, $directions);
    }

    /**
     * The articles in sets with no likeness between them: no group reaches from one into another.
     *
     * @param array<int, array<int, float>> $alike
     * @return list<non-empty-list<int>>
     */
    private static function connected(int $count, array $alike): array
    {
        $sets = [];
        $seen = [];
        for ($start = 0; $start < $count; ++$start) {
            if (isset($seen[$start])) {
                continue;
            }
            $seen[$start] = true;
            $set = [$start];
            for ($next = 0; isset($set[$next]); ++$next) {
                foreach ($alike[$set[$next]] ?? [] as $other => $value) {
                    if ($value >= self::ALIKE && !isset($seen[$other])) {
                        $seen[$other] = true;
                        $set[] = $other;
                    }
                }
            }
            sort($set);
            $sets[] = $set;
        }

        return $sets;
    }

    /**
     * The two groups most alike joined, again and again, while they are alike enough.
     *
     * @param non-empty-list<int> $members
     * @param array<int, array<int, float>> $alike
     * @return list<non-empty-list<int>>
     */
    private static function joined(array $members, array $alike): array
    {
        $groups = array_map(static fn (int $i): array => [$i], $members);
        do {
            $most = self::ALIKE;
            $pair = null;
            foreach ($groups as $a => $one) {
                foreach ($groups as $b => $other) {
                    if ($b >= $a) {
                        break;
                    }
                    $value = self::average($one, $other, $alike);
                    if ($value >= $most) {
                        [$most, $pair] = [$value, [$b, $a]];
                    }
                }
            }
            if ($pair !== null) {
                [$first, $second] = $pair;
                $groups[$first] = [...$groups[$first], ...$groups[$second]];
                sort($groups[$first]);
                unset($groups[$second]);
            }
        } while ($pair !== null);

        return array_values($groups);
    }

    /**
     * @param non-empty-list<int> $one
     * @param non-empty-list<int> $other
     * @param array<int, array<int, float>> $alike
     */
    private static function average(array $one, array $other, array $alike): float
    {
        $sum = 0.0;
        foreach ($one as $i) {
            foreach ($other as $j) {
                $sum += $alike[$i][$j] ?? 0.0;
            }
        }

        return $sum / (count($one) * count($other));
    }
}
