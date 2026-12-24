<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Edition\Arrivals;
use App\Domain\Edition\Article;
use App\Domain\Edition\Meaning;
use App\Domain\Edition\Topic;
use App\Domain\Edition\Video;
use DateTimeImmutable;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;

use function Safe\json_decode;

/** The items kept, as an edition is made of them (`migrations/001-sync.sql`, `020-editions.sql`). */
final readonly class PostgresArrivals implements Arrivals
{
    private const string OF_FEEDS = " FROM items i JOIN sources s ON s.id = i.source_id AND s.kind = 'feed'"
        . " AND s.topic <> 'none' LEFT JOIN item_meanings m ON m.item_id = i.id";

    public function __construct(private PDO $pdo)
    {
    }

    public function articles(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $articles = [];
        foreach (
            $this->rows(
                'SELECT s.name, s.topic, i.title, i.url, i.fields, m.model, m.direction, '
                . Times::column('published_at') . ', ' . Times::column('first_seen_at') . self::OF_FEEDS
                . ' WHERE i.first_seen_at >= ? AND i.first_seen_at < ? ORDER BY i.id',
                [Times::write($from), Times::write($until)],
            ) as $row
        ) {
            $topic = Topic::tryFrom(self::text($row, 'topic'));
            $seenAt = Times::read($row['first_seen_at'] ?? null);
            if ($topic === null || $seenAt === null) {
                throw new RuntimeException('A stored article is none');
            }
            $fields = self::fields($row);
            $articles[] = new Article(
                self::text($row, 'name'),
                $topic,
                self::text($row, 'title'),
                $fields['summary'][0] ?? '',
                is_string($row['url'] ?? null) ? $row['url'] : null,
                Times::read($row['published_at'] ?? null),
                $seenAt,
                $fields['category'] ?? [],
                self::meaning($row),
            );
        }

        return $articles;
    }

    public function videos(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $videos = [];
        foreach (
            $this->rows(
                "SELECT i.source_item_id, i.title, i.fields, " . Times::column('i.published_at', 'published_at')
                . ", (SELECT COUNT(*) FROM items o WHERE o.source_id = i.source_id"
                . " AND o.fields->'channelId' = i.fields->'channelId') AS uploads"
                . " FROM items i JOIN sources s ON s.id = i.source_id AND s.kind = 'youtube'"
                . " WHERE i.first_seen_at >= ? AND i.first_seen_at < ? AND i.fields->'baseline'->>0 = 'no'"
                . ' ORDER BY i.id',
                [Times::write($from), Times::write($until)],
            ) as $row
        ) {
            $fields = self::fields($row);
            $videos[] = new Video(
                $fields['channelId'][0] ?? '',
                $fields['channel'][0] ?? 'YouTube',
                self::text($row, 'title'),
                'https://www.youtube.com/watch?v=' . rawurlencode(self::text($row, 'source_item_id')),
                Times::read($row['published_at'] ?? null),
                is_numeric($row['uploads'] ?? null) ? (int) $row['uploads'] : 0,
            );
        }

        return $videos;
    }

    public function withoutMeaning(DateTimeImmutable $since, int $most): array
    {
        $texts = [];
        foreach (
            $this->rows(
                'SELECT i.id, i.title, i.fields' . self::OF_FEEDS
                . ' WHERE i.first_seen_at >= ? AND m.item_id IS NULL ORDER BY i.id LIMIT ?',
                [Times::write($since), $most],
            ) as $row
        ) {
            $summary = self::fields($row)['summary'][0] ?? '';
            $texts[self::text($row, 'id')] = self::text($row, 'title') . '. ' . mb_substr($summary, 0, 300);
        }

        return $texts;
    }

    public function giveMeaning(array $meanings): void
    {
        AtOnce::change($this->pdo, 'The meanings', function () use ($meanings): void {
            $insert = $this->pdo->prepare(
                'INSERT INTO item_meanings (item_id, model, direction)'
                . ' SELECT id, ?, CAST(? AS real[]) FROM items WHERE id = CAST(? AS uuid)'
                . ' ON CONFLICT (item_id) DO UPDATE SET model = EXCLUDED.model, direction = EXCLUDED.direction',
            );
            foreach ($meanings as $id => $meaning) {
                $insert->execute([$meaning->model, '{' . implode(',', $meaning->direction) . '}', $id]);
            }
        });
    }

    /** @param array<array-key, mixed> $row */
    private static function meaning(array $row): ?Meaning
    {
        $model = self::text($row, 'model');
        $direction = trim(self::text($row, 'direction'), '{}');

        return $model === '' || $direction === ''
            ? null
            : new Meaning($model, array_map(floatval(...), explode(',', $direction)));
    }

    /** @param array<array-key, mixed> $row */
    private static function text(array $row, string $name): string
    {
        return is_string($row[$name] ?? null) ? $row[$name] : '';
    }

    /**
     * @param array<array-key, mixed> $row
     * @return array<array-key, list<string>>
     */
    private static function fields(array $row): array
    {
        try {
            $fields = json_decode(self::text($row, 'fields'), true);
        } catch (JsonException $exception) {
            throw new RuntimeException('A stored item has fields that are no JSON', 0, $exception);
        }

        return array_map(
            static fn (mixed $values): array => array_values(array_filter((array) $values, is_string(...))),
            is_array($fields) ? $fields : [],
        );
    }

    /**
     * @param list<string|int|null> $values
     * @return list<array<array-key, mixed>>
     */
    private function rows(string $sql, array $values): array
    {
        try {
            $query = $this->pdo->prepare($sql);
            foreach ($values as $i => $value) {
                $query->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $query->execute();

            return array_values(array_filter($query->fetchAll(PDO::FETCH_ASSOC), is_array(...)));
        } catch (PDOException $exception) {
            throw new RuntimeException('What came could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
