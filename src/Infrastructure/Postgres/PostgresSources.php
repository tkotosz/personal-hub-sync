<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ListSources\ReadModel\ListedSource;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Application\ListSources\ReadModel\SourcePage;
use App\Domain\Edition\Topic;
use App\Domain\FeedUrl;
use App\Domain\FetchInterval;
use App\Domain\ItemLink;
use App\Domain\KeepCount;
use App\Domain\Problem;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\SourceName;
use App\Domain\Sources;
use App\Domain\SourceStatus;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;

use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\preg_match;

/** The sources in the service's PostgreSQL database (`migrations/001-sync.sql`). */
final readonly class PostgresSources implements Sources, ListedSources
{
    private const string COLUMNS
        = 'id, name, kind, enabled, fetch_every_seconds, keep, feed_url, feed_item_link, announcing, state,'
        . ' fetch_asked, topic';

    public function __construct(private PDO $pdo)
    {
    }

    public function addFeed(
        SourceName $name,
        FeedUrl $url,
        ItemLink $itemLink,
        FetchInterval $interval,
        KeepCount $keep,
        DateTimeImmutable $at,
        Topic $topic = Topic::None,
    ): Source {
        $source = new Source(
            Uuid7::at($at),
            $name,
            SourceKind::Feed,
            true,
            $interval,
            $keep,
            $url,
            $itemLink,
            false,
            $at,
            topic: $topic,
        );
        try {
            $this->pdo->prepare(
                'INSERT INTO sources (' . self::COLUMNS . ', created_at)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            )->execute([
                $source->id,
                $name->asString(),
                SourceKind::Feed->value,
                'true',
                $interval->seconds(),
                $keep->count(),
                $url->asString(),
                $itemLink->value,
                'false',
                '{}',
                'false',
                $topic->value,
                Times::write($at),
            ]);
        } catch (PDOException $exception) {
            throw new RuntimeException('The source could not be saved: ' . $exception->getMessage(), 0, $exception);
        }

        return $source;
    }

    public function find(string $id): ?Source
    {
        return self::isUuid($id) ? $this->one('id = CAST(? AS uuid)', $id) : null;
    }

    public function named(SourceName $name): ?Source
    {
        return $this->one('name = ?', $name->asString());
    }

    public function all(): array
    {
        return array_map(
            static fn (array $row): Source => self::fromRow($row),
            $this->rows('SELECT ' . self::select() . ' FROM sources ORDER BY id', []),
        );
    }

    public function save(Source $source): void
    {
        $status = $source->status;
        try {
            if ($source->kind === SourceKind::Goodreads && !$this->pdo->inTransaction()) {
                // A manual request that waited for this export already got its result.
                $this->pdo->prepare(
                    'UPDATE sources SET enabled = ?, keep = ?, fetch_asked = fetch_asked OR'
                    . ' (CAST(? AS bool) AND last_fetch_at IS NOT DISTINCT FROM CAST(? AS timestamptz)) WHERE id = ?',
                )->execute([
                    $source->enabled ? 'true' : 'false',
                    $source->keep->count(),
                    $source->fetchAsked ? 'true' : 'false',
                    Times::write($status->lastFetchAt),
                    $source->id,
                ]);
                return;
            }
            if ($source->kind === SourceKind::YouTube && !$this->pdo->inTransaction()) {
                // A switch changes the schedule immediately. Disabling also erases the subscription cache.
                $this->pdo->prepare(
                    "WITH changed AS (UPDATE sources SET enabled = ?, fetch_every_seconds = ?,"
                    . " fetch_asked = fetch_asked OR ?, state = CASE WHEN enabled AND NOT CAST(? AS bool)"
                    . " THEN '{}'::jsonb WHEN enabled <> CAST(? AS bool) THEN state - 'next' ELSE state END"
                    . " WHERE id = ? RETURNING id, enabled)"
                    . " DELETE FROM items USING changed WHERE source_id = changed.id AND NOT changed.enabled",
                )->execute([
                    $source->enabled ? 'true' : 'false',
                    $source->interval->seconds(),
                    $source->fetchAsked ? 'true' : 'false',
                    $source->enabled ? 'true' : 'false',
                    $source->enabled ? 'true' : 'false',
                    $source->id,
                ]);
                return;
            }
            // HTTP can read the previous status while the worker holds its row lock.
            // Never write that old baseline flag or state back after waiting for the lock.
            if (
                in_array(
                    $source->kind,
                    [SourceKind::Discovery, SourceKind::Tmdb, SourceKind::HuCinema, SourceKind::Anime,
                        SourceKind::Movies, SourceKind::Manga],
                    true,
                )
                && !$this->pdo->inTransaction()
            ) {
                $this->pdo->prepare(
                    'UPDATE sources SET enabled = ?, fetch_every_seconds = ?, keep = ?,'
                    . ' fetch_asked = fetch_asked OR ? WHERE id = ?',
                )->execute([
                    $source->enabled ? 'true' : 'false',
                    $source->interval->seconds(),
                    $source->keep->count(),
                    $source->fetchAsked ? 'true' : 'false',
                    $source->id,
                ]);
                return;
            }
            $this->pdo->prepare(
                'UPDATE sources SET enabled = ?, fetch_every_seconds = ?, keep = ?, feed_url = ?, feed_item_link = ?,'
                . ' topic = ?, announcing = ?, state = CAST(? AS jsonb), fetch_asked = ?,'
                . ' last_fetch_at = ?, last_success_at = ?, failing_since = ?, problem_at = ?, problem_message = ?,'
                . ' problem_what_to_do = ?, problem_owner_must_act = ?, notice_sent_at = ? WHERE id = ?',
            )->execute([
                $source->enabled ? 'true' : 'false',
                $source->interval->seconds(),
                $source->keep->count(),
                $source->feedUrl?->asString(),
                $source->itemLink->value,
                $source->topic->value,
                $source->announcing ? 'true' : 'false',
                json_encode((object) $source->state),
                $source->fetchAsked ? 'true' : 'false',
                Times::write($status->lastFetchAt),
                Times::write($status->lastSuccessAt),
                Times::write($status->failingSince),
                Times::write($status->lastProblem?->at),
                $status->lastProblem?->message,
                $status->lastProblem?->whatToDo,
                $status->lastProblem?->ownerMustAct === true ? 'true' : 'false',
                Times::write($status->noticeSentAt),
                $source->id,
            ]);
        } catch (PDOException $exception) {
            throw new RuntimeException('The source could not be saved: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function delete(Source $source): void
    {
        try {
            // its items go with it (ON DELETE CASCADE)
            $this->pdo->prepare('DELETE FROM sources WHERE id = ?')->execute([$source->id]);
        } catch (PDOException $exception) {
            throw new RuntimeException('The source could not be deleted: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function page(int $first, ?string $afterId): SourcePage
    {
        $rows = $this->rows(
            self::listed() . ($afterId === null ? '' : ' WHERE id > CAST(:after AS uuid)')
            . ' ORDER BY id LIMIT :limit',
            ['after' => $afterId, 'limit' => $first + 1],
        );
        $sources = array_map(self::listedSource(...), $rows);
        $total = $this->rows('SELECT COUNT(*) AS total FROM sources', [])[0]['total'] ?? 0;

        return new SourcePage(
            array_slice($sources, 0, $first),
            count($sources) > $first,
            is_numeric($total) ? (int) $total : 0,
        );
    }

    public function source(string $id): ?ListedSource
    {
        if (!self::isUuid($id)) {
            return null;
        }
        $rows = $this->rows(self::listed() . ' WHERE id = CAST(:id AS uuid)', ['id' => $id]);

        return $rows === [] ? null : self::listedSource($rows[0]);
    }

    /** The query of a source with how many items are kept from it and when the newest was first seen. */
    private static function listed(): string
    {
        return 'SELECT ' . self::select() . ', item_count, ' . Times::column('newest_item_at')
            . ' FROM (SELECT *, (SELECT COUNT(*) FROM items i WHERE i.source_id = sources.id) AS item_count,'
            . ' (SELECT MAX(first_seen_at) FROM items i WHERE i.source_id = sources.id) AS newest_item_at'
            . ' FROM sources) s';
    }

    /** @param array<string, mixed> $row */
    private static function listedSource(array $row): ListedSource
    {
        return new ListedSource(
            self::fromRow($row),
            is_numeric($row['item_count'] ?? null) ? (int) $row['item_count'] : 0,
            Times::read($row['newest_item_at'] ?? null),
        );
    }

    private function one(string $where, string $value): ?Source
    {
        $rows = $this->rows('SELECT ' . self::select() . " FROM sources WHERE $where", [1 => $value]);

        return $rows === [] ? null : self::fromRow($rows[0]);
    }

    private static function select(): string
    {
        return self::COLUMNS . ', ' . implode(', ', array_map(Times::column(...), [
            'created_at',
            'last_fetch_at',
            'last_success_at',
            'failing_since',
            'problem_at',
            'notice_sent_at',
        ])) . ', problem_message, problem_what_to_do, problem_owner_must_act';
    }

    /**
     * @param array<int|string, string|int|null> $values by position (from 1) or by name; a null named value is left out
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $values): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            foreach ($values as $key => $value) {
                if ($value !== null) {
                    $statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
                }
            }
            $statement->execute();
            $rows = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $named = [];
                foreach (is_array($row) ? $row : [] as $column => $value) {
                    $named[(string) $column] = $value;
                }
                $rows[] = $named;
            }

            return $rows;
        } catch (PDOException $exception) {
            throw new RuntimeException('The sources could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @param array<string, mixed> $row */
    private static function fromRow(array $row): Source
    {
        $id = $row['id'] ?? null;
        $name = SourceName::from(is_string($row['name'] ?? null) ? $row['name'] : '');
        $kind = SourceKind::tryFrom(is_string($row['kind'] ?? null) ? $row['kind'] : '');
        $seconds = $row['fetch_every_seconds'] ?? null;
        $interval = FetchInterval::from(is_numeric($seconds) ? (int) $seconds : 0);
        $keep = KeepCount::from(is_numeric($row['keep'] ?? null) ? (int) $row['keep'] : 0);
        $url = is_string($row['feed_url'] ?? null) ? FeedUrl::from($row['feed_url']) : null;
        $createdAt = Times::read($row['created_at'] ?? null);
        $itemLink = ItemLink::tryFrom(is_string($row['feed_item_link'] ?? null) ? $row['feed_item_link'] : '');
        $topic = Topic::tryFrom(is_string($row['topic'] ?? null) ? $row['topic'] : '');
        if (
            $itemLink === null || $topic === null || !is_string($id) || $id === ''
            || !$name instanceof SourceName || $kind === null
            || !$interval instanceof FetchInterval || !$keep instanceof KeepCount
            || ($url !== null && !$url instanceof FeedUrl) || $createdAt === null
        ) {
            throw new RuntimeException('A stored source is not a source');
        }
        $problemAt = Times::read($row['problem_at'] ?? null);

        return new Source(
            $id,
            $name,
            $kind,
            (bool) ($row['enabled'] ?? false),
            $interval,
            $keep,
            $url,
            $itemLink,
            (bool) ($row['announcing'] ?? false),
            $createdAt,
            new SourceStatus(
                Times::read($row['last_fetch_at'] ?? null),
                Times::read($row['last_success_at'] ?? null),
                Times::read($row['failing_since'] ?? null),
                $problemAt === null ? null : new Problem(
                    $problemAt,
                    is_string($row['problem_message'] ?? null) ? $row['problem_message'] : '',
                    is_string($row['problem_what_to_do'] ?? null) ? $row['problem_what_to_do'] : '',
                    (bool) ($row['problem_owner_must_act'] ?? false),
                ),
                Times::read($row['notice_sent_at'] ?? null),
            ),
            self::state($row['state'] ?? null),
            (bool) ($row['fetch_asked'] ?? false),
            $topic,
        );
    }

    /** @return array<string, string|int> */
    private static function state(mixed $json): array
    {
        try {
            $decoded = is_string($json) ? json_decode($json, true) : [];
        } catch (JsonException $exception) {
            throw new RuntimeException('A stored source has a state that is no JSON', 0, $exception);
        }
        $state = [];
        foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
            if (is_string($key) && (is_string($value) || is_int($value))) {
                $state[$key] = $value;
            }
        }

        return $state;
    }

    private static function isUuid(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id) === 1;
    }
}
