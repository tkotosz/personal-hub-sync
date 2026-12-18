<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ListItems\ReadModel\ItemPage;
use App\Application\ListItems\ReadModel\ListedItems;
use App\Domain\IncomingItem;
use App\Domain\IncomingItems;
use App\Domain\Item;
use App\Domain\Items;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\SourceName;
use App\Infrastructure\ItemReceived;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\preg_match;

/**
 * The items in the service's PostgreSQL database (`migrations/001-sync.sql`). New items and their
 * `sync.item.received` events (into the outbox table, through the same connection) are saved in
 * one transaction, with the purge of the source's oldest.
 */
final readonly class PostgresItems implements Items, ListedItems
{
    private const string COLUMNS = 'i.id, s.name AS source, i.source_item_id, i.title, i.url, i.fields';

    public function __construct(private PDO $pdo, private EventRecorder $events)
    {
    }

    public function keepNew(Source $source, IncomingItems $incoming, DateTimeImmutable $at): array
    {
        $new = [];
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $youtube = $source->kind === SourceKind::YouTube;
            $insert = $this->pdo->prepare(
                'INSERT INTO items (id, source_id, source_item_id, title, url, published_at, fields, first_seen_at)'
                . ' VALUES (?, ?, ?, ?, ?, ?, CAST(? AS jsonb), ?) ON CONFLICT (source_id, source_item_id) DO NOTHING',
            );
            foreach (array_reverse($incoming->items) as $incomingItem) {
                $seenAt = $at->modify('+' . count($new) . ' milliseconds');
                $item = self::newItem($source->name, $incomingItem, Uuid7::at($seenAt), $seenAt);
                $insert->execute([
                    $item->id,
                    $source->id,
                    $item->sourceItemId,
                    $item->title,
                    $item->url,
                    Times::write($item->publishedAt),
                    json_encode((object) $item->fields),
                    Times::write($seenAt),
                ]);
                if ($insert->rowCount() === 0) {
                    if ($youtube) {
                        $this->pdo->prepare(
                            "UPDATE items SET title = ?, published_at = ?, fields = CAST(? AS jsonb)"
                            . " || jsonb_build_object('baseline', fields->'baseline')"
                            . " WHERE source_id = ? AND source_item_id = ?",
                        )->execute([
                            $item->title,
                            Times::write($item->publishedAt),
                            json_encode($item->fields),
                            $source->id,
                            $item->sourceItemId,
                        ]);
                    }
                    continue; // seen before
                }
                $new[] = $item;
                if (
                    $source->announcing && ($source->kind !== SourceKind::YouTube
                    || ($item->fields['baseline'][0] ?? null) === 'no')
                ) {
                    $this->events->record('sync.item.received', $item->id, ItemReceived::data($item));
                }
            }
            if ($youtube) {
                $this->pdo->prepare(
                    "DELETE FROM items WHERE source_id = ? AND (first_seen_at < ? OR NOT"
                    . " jsonb_exists(CAST(? AS jsonb), 'sub:' || (fields->'channelId'->>0)))",
                )->execute([$source->id, Times::write($at->modify('-28 days')), json_encode($incoming->state)]);
            } else {
                $this->purge($source, $incoming);
            }
            if ($own) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('The items could not be saved: ' . $exception->getMessage(), 0, $exception);
        }

        return $new;
    }

    public function page(
        int $first,
        ?string $afterId,
        ?string $source,
        ?DateTimeImmutable $since,
        ?DateTimeImmutable $publishedSince = null,
        ?string $channel = null,
    ): ItemPage {
        $where = [];
        $values = [];
        if ($source !== null) {
            $where[] = 's.name = :source';
            $values['source'] = $source;
        }
        if ($since !== null) {
            $where[] = 'i.first_seen_at >= CAST(:since AS timestamptz)';
            $values['since'] = Times::write($since);
        }
        if ($publishedSince !== null) {
            $where[] = 'i.published_at >= CAST(:published AS timestamptz)';
            $values['published'] = Times::write($publishedSince);
            if ($channel !== null) {
                $where[] = "i.fields->'channelId'->>0 = :channel";
                $values['channel'] = $channel;
            }
            if ($since !== null) {
                $where[] = "i.fields->'baseline'->>0 = 'no'";
            }
        }
        $filter = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $total = $this->rows(
            "SELECT COUNT(*) AS total FROM items i JOIN sources s ON s.id = i.source_id$filter",
            $values,
        );
        if ($afterId !== null && self::isUuid($afterId)) {
            $where[] = $publishedSince === null ? 'i.id < CAST(:after AS uuid)'
                : '(i.published_at, i.id) < (SELECT published_at, id FROM items WHERE id = CAST(:after AS uuid))';
            $values['after'] = $afterId;
        }
        $rows = $this->rows(
            'SELECT ' . self::select() . ' FROM items i JOIN sources s ON s.id = i.source_id'
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ($publishedSince === null ? ' ORDER BY i.id DESC' : ' ORDER BY i.published_at DESC, i.id DESC')
            . ' LIMIT :limit',
            [...$values, 'limit' => $first + 1],
        );
        $items = array_map(self::stored(...), $rows);
        $count = $total[0]['total'] ?? 0;

        return new ItemPage(
            array_slice($items, 0, $first),
            count($items) > $first,
            is_numeric($count) ? (int) $count : 0,
        );
    }

    public function item(string $id): ?Item
    {
        if ($id !== '' && preg_match('/^tt[0-9]+$/D', $id) === 1) {
            $row = $this->rows(
                'SELECT detail, revision, ' . Times::column('first_seen_at')
                . ' FROM discovery_movies WHERE imdb_id = :id AND revision > 0',
                ['id' => $id],
            )[0] ?? null;
            $name = SourceName::from('imdbdiscovery');
            $at = Times::read($row['first_seen_at'] ?? null);
            if ($row === null || !$name instanceof SourceName || $at === null) {
                return null;
            }

            return self::newItem($name, PostgresDiscovery::movie($row), $id, $at);
        }
        if (!self::isUuid($id)) {
            return null;
        }
        $rows = $this->rows(
            'SELECT ' . self::select() . ' FROM items i JOIN sources s ON s.id = i.source_id'
            . ' WHERE i.id = CAST(:id AS uuid)',
            ['id' => $id],
        );

        return $rows === [] ? null : self::stored($rows[0]);
    }

    /**
     * Only the newest `keep` items of the source stay, and those the source still lists.
     *
     * @throws PDOException
     * @throws JsonException
     */
    private function purge(Source $source, IncomingItems $incoming): void
    {
        $listed = $source->kind === SourceKind::Discovery ? [] : array_map(
            static fn (IncomingItem $item): string => $item->sourceItemId,
            $incoming->items,
        );
        $this->pdo->prepare(
            // a name used once each: PostgreSQL's prepared statements take no name twice
            'DELETE FROM items WHERE source_id = :source AND id NOT IN'
            . ' (SELECT id FROM items WHERE source_id = :same_source ORDER BY id DESC LIMIT :keep)'
            . ' AND source_item_id NOT IN (SELECT jsonb_array_elements_text(CAST(:listed AS jsonb)))',
        )->execute([
            'source' => $source->id,
            'same_source' => $source->id,
            'keep' => $source->keep->count(),
            'listed' => json_encode($listed),
        ]);
    }

    private static function select(): string
    {
        return self::COLUMNS . ', ' . Times::column('published_at') . ', ' . Times::column('first_seen_at');
    }

    /** @param non-empty-string $id */
    private static function newItem(SourceName $source, IncomingItem $incoming, string $id, DateTimeImmutable $at): Item
    {
        return new Item(
            $id,
            $source,
            $incoming->sourceItemId,
            $incoming->title,
            $incoming->url,
            $incoming->publishedAt,
            $incoming->fields,
            $at,
        );
    }

    /**
     * @param array<string, string|int|null> $values by name; a null one is left out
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
            throw new RuntimeException('The items could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /** @param array<string, mixed> $row */
    private static function stored(array $row): Item
    {
        $id = $row['id'] ?? null;
        $source = SourceName::from(is_string($row['source'] ?? null) ? $row['source'] : '');
        $sourceItemId = $row['source_item_id'] ?? null;
        $seenAt = Times::read($row['first_seen_at'] ?? null);
        if (
            !is_string($id) || $id === '' || !$source instanceof SourceName || !is_string($sourceItemId)
            || $sourceItemId === '' || $seenAt === null
        ) {
            throw new RuntimeException('A stored item is not an item');
        }

        return new Item(
            $id,
            $source,
            $sourceItemId,
            is_string($row['title'] ?? null) ? $row['title'] : '',
            is_string($row['url'] ?? null) ? $row['url'] : null,
            Times::read($row['published_at'] ?? null),
            self::fields($row['fields'] ?? null),
            $seenAt,
        );
    }

    /** @return array<string, list<string>> */
    private static function fields(mixed $json): array
    {
        try {
            $decoded = is_string($json) ? json_decode($json, true) : [];
        } catch (JsonException $exception) {
            throw new RuntimeException('A stored item has fields that are no JSON', 0, $exception);
        }
        $fields = [];
        foreach (is_array($decoded) ? $decoded : [] as $name => $values) {
            if (is_string($name) && is_array($values)) {
                $fields[$name] = array_values(array_filter($values, is_string(...)));
            }
        }

        return $fields;
    }

    private static function isUuid(string $id): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id) === 1;
    }
}
