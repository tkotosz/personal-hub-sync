<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Discovery;
use App\Domain\FetchProblem;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Source;
use App\Infrastructure\Imdb\TitleBasics;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

use function Safe\json_decode;
use function Safe\json_encode;

final readonly class PostgresDiscovery implements Discovery
{
    public function __construct(private PDO $pdo, private TitleBasics $dataset, private int $minimum)
    {
    }

    public function scan(Source $source): IncomingItems|FetchProblem
    {
        if (!$this->pdo->inTransaction()) {
            throw new RuntimeException('Discovery requires a worker transaction');
        }
        $start = microtime(true);
        $this->pdo->exec('SAVEPOINT snapshot');
        try {
            $count = $this->stage();
            $previous = (int) ($source->state['movies'] ?? 0);
            if ($count < max($this->minimum, $previous * 0.9)) {
                throw new RuntimeException("Too few IMDb movies ($count, previously $previous)");
            }
            $items = $this->compare($source->announcing);
            return new IncomingItems($items, [
                'movies' => $count,
                'changes' => count($items),
                'seconds' => (int) ceil(microtime(true) - $start),
                'scans' => (int) ($source->state['scans'] ?? 0) + 1,
            ]);
        } catch (Throwable $error) {
            $this->pdo->exec('ROLLBACK TO SAVEPOINT snapshot');
            return new FetchProblem(
                $error instanceof RuntimeException && !$error instanceof PDOException
                    ? $error->getMessage() : 'IMDb scan failed during transfer or staging',
                'Check the title.basics download, movie count and changes against the last good scan. Retry Fetch now.',
            );
        }
    }

    private function stage(): int
    {
        $this->pdo->exec('CREATE TEMP TABLE snapshot (id text PRIMARY KEY, detail jsonb, fp uuid) ON COMMIT DROP');
        $insert = $this->pdo->prepare(<<<'SQL'
            INSERT INTO snapshot
            SELECT movie->>'id', movie, md5(jsonb_build_array(movie->'year', movie->'genres')::text)::uuid
            FROM jsonb_array_elements(?::jsonb) movie
            SQL);
        $batch = [];
        $count = 0;
        foreach ($this->dataset->movies() as $movie) {
            ++$count;
            $batch[] = $movie;
            if (count($batch) === 2000) {
                $insert->execute([json_encode($batch)]);
                $batch = [];
            }
        }
        $insert->execute([json_encode($batch)]);
        $this->pdo->exec('ANALYZE snapshot');
        return $count;
    }

    /** @return list<IncomingItem> */
    private function compare(bool $announce): array
    {
        if (!$announce) {
            $this->pdo->exec('INSERT INTO discovery_movies (imdb_id, fingerprint, revision) '
                . 'SELECT id, fp, 0 FROM snapshot');
            return [];
        }
        $this->pdo->exec(<<<'SQL'
            CREATE TEMP TABLE delta ON COMMIT DROP AS
            SELECT s.*, coalesce(m.revision, 0) + 1 AS revision
            FROM snapshot s LEFT JOIN discovery_movies m ON m.imdb_id = s.id
            WHERE m.imdb_id IS NULL OR (m.revision > 0 AND m.fingerprint <> s.fp)
            SQL);
        $total = $this->pdo->prepare('SELECT count(*) FROM delta');
        $total->execute();
        $changes = (int) $total->fetchColumn();
        if ($changes > 2000) {
            throw new RuntimeException("Stopped $changes IMDb announcements (limit 2000)");
        }
        $this->pdo->exec(<<<'SQL'
            INSERT INTO discovery_movies (imdb_id, fingerprint, revision, detail)
            SELECT id, fp, revision, detail FROM delta
            ON CONFLICT (imdb_id) DO UPDATE SET fingerprint = excluded.fingerprint,
                revision = excluded.revision, detail = excluded.detail
            SQL);
        $this->pdo->exec(<<<'SQL'
            UPDATE discovery_movies m SET detail = CASE WHEN revision > 0 THEN s.detail END, fingerprint = s.fp
            FROM snapshot s WHERE m.imdb_id = s.id AND
                (m.fingerprint <> s.fp OR (revision > 0 AND m.detail <> s.detail))
            SQL);
        $items = [];
        $query = $this->pdo->prepare(<<<'SQL'
            SELECT d.detail, d.revision, first_seen_at FROM delta d JOIN discovery_movies m ON m.imdb_id = d.id
            ORDER BY d.id
            SQL);
        $query->execute();
        /** @var list<array<string,mixed>> $rows */
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $items[] = self::movie($row);
        }
        return $items;
    }

    /** @param array<string,mixed> $row */
    public static function movie(array $row): IncomingItem
    {
        if (!is_string($row['detail']) || !is_string($row['first_seen_at']) || !is_int($row['revision'])) {
            throw new RuntimeException('Invalid discovery record');
        }
        /** @var array{id:non-empty-string,title:string,original:?string,year:?string,genres:list<string>} $movie */
        $movie = json_decode($row['detail'], true);
        $id = $movie['id'];
        $year = $movie['year'];
        $fields = [
            'imdbId' => [$id],
            'genres' => $movie['genres'],
            'genreText' => [implode(', ', $movie['genres'])],
            'displayTitle' => [$movie['title'] . ($year === null ? '' : " ($year)")],
            'firstSeen' => [$row['first_seen_at']],
        ];
        if ($movie['original'] !== null) {
            $fields['originalTitle'] = [$movie['original']];
        }
        if ($year !== null) {
            $fields['year'] = [$year];
        }
        return new IncomingItem(
            $id . ':' . $row['revision'],
            $movie['title'],
            "https://www.imdb.com/title/$id/",
            null,
            $fields,
        );
    }
}
