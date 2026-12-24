<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Edition\Choice;
use App\Domain\Edition\Edition;
use App\Domain\Edition\Editions;
use App\Domain\Edition\Headline;
use App\Domain\Edition\KeptEdition;
use App\Domain\Edition\Paper;
use App\Domain\Edition\Section;
use App\Domain\Edition\Story;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use JsonException;
use PDO;
use PDOException;
use RuntimeException;
use Tkotosz\CloudEventsOutbox\EventRecorder;

use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\preg_match;

/**
 * The editions in the service's PostgreSQL database (`migrations/020-editions.sql`). That one is out is told through
 * the notifier (personal-hub `contract/notifications.md`), with an event in the same transaction.
 */
final readonly class PostgresEditions implements Editions
{
    private const string STORIES = 'SELECT id, day::text AS day, section, title, summary, source, url, papers,'
        . ' choice, ';

    public function __construct(private PDO $pdo, private EventRecorder $events)
    {
    }

    public function has(string $day): bool
    {
        return $this->rows('SELECT 1 AS one FROM editions WHERE day = CAST(? AS date)', [$day]) !== [];
    }

    public function keep(Edition $edition, bool $tell): void
    {
        AtOnce::change($this->pdo, 'The edition', function () use ($edition, $tell): void {
            $insert = $this->pdo->prepare(
                'INSERT INTO editions (day, made_at, found) VALUES (CAST(? AS date), ?, CAST(? AS jsonb))'
                . ' ON CONFLICT (day) DO NOTHING',
            );
            $insert->execute([$edition->day, Times::write($edition->madeAt), json_encode((object) $edition->found)]);
            if ($insert->rowCount() === 0) {
                return;
            }
            $story = $this->pdo->prepare(
                'INSERT INTO edition_stories (id, day, place, section, title, summary, source, url,'
                . ' published_at, papers) VALUES (?, CAST(? AS date), ?, ?, ?, ?, ?, ?, ?, CAST(? AS jsonb))',
            );
            foreach ($edition->headlines as $place => $headline) {
                $story->execute([
                    Uuid7::at($edition->madeAt),
                    $edition->day,
                    $place,
                    $headline->section->value,
                    $headline->title,
                    $headline->summary,
                    $headline->source,
                    $headline->url,
                    Times::write($headline->publishedAt),
                    json_encode($headline->papers),
                ]);
            }
            if ($tell) {
                $this->events->record('sync.notification.requested', $edition->day, [
                    'dedupeKey' => "daybreak:{$edition->day}",
                    'title' => 'Daybreak: ' . count($edition->headlines) . ' stories this morning',
                    'text' => self::teaser($edition->headlines),
                    'link' => '/morning',
                    'group' => 'daybreak',
                    'urgency' => 'normal',
                ]);
            }
        });
    }

    public function find(?string $day): ?KeptEdition
    {
        $row = $this->rows(
            'SELECT day::text AS day, found, ' . Times::column('made_at') . ' FROM editions'
            . ($day === null ? ' ORDER BY day DESC LIMIT 1' : ' WHERE day = CAST(? AS date)'),
            $day === null ? [] : [$day],
        )[0] ?? null;
        if ($row === null) {
            return null;
        }
        $madeAt = Times::read($row['made_at'] ?? null) ?? throw new RuntimeException('A stored edition is none');
        $found = [];
        foreach (self::json($row, 'found') as $name => $count) {
            $section = Section::tryFrom((string) $name);
            if ($section !== null && is_int($count)) {
                $found[$section->value] = $count;
            }
        }

        return new KeptEdition(self::text($row, 'day'), $madeAt, $this->stories(
            'WHERE day = CAST(? AS date) ORDER BY place',
            [self::text($row, 'day')],
        ), $found);
    }

    public function days(int $most): array
    {
        return array_map(
            static fn (array $row): string => self::text($row, 'day'),
            $this->rows('SELECT day::text AS day FROM editions ORDER BY editions.day DESC LIMIT ' . $most, []),
        );
    }

    public function saved(): array
    {
        return $this->stories('WHERE choice = ? ORDER BY chosen_at DESC, id', [Choice::Saved->value]);
    }

    public function choose(string $storyId, ?Choice $choice, DateTimeImmutable $at): ?Story
    {
        if (preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $storyId) !== 1) {
            return null;
        }
        AtOnce::change($this->pdo, 'The choice', function () use ($storyId, $choice, $at): void {
            $this->pdo->prepare('UPDATE edition_stories SET choice = ?, chosen_at = ? WHERE id = CAST(? AS uuid)')
                ->execute([$choice?->value, $choice === null ? null : Times::write($at), $storyId]);
        });

        return $this->stories('WHERE id = CAST(? AS uuid)', [$storyId])[0] ?? null;
    }

    /** @param list<Headline> $headlines */
    private static function teaser(array $headlines): string
    {
        $news = array_filter(
            $headlines,
            static fn (Headline $one): bool => !in_array($one->section, [Section::Videos, Section::Cinema], true),
        );
        $first = array_slice($news === [] ? $headlines : array_values($news), 0, 3);

        return mb_strimwidth(
            implode(' · ', array_map(static fn (Headline $one): string => $one->title, $first)),
            0,
            300,
            '…',
        );
    }

    /**
     * @param list<string> $values
     * @return list<Story>
     */
    private function stories(string $where, array $values): array
    {
        return array_map(
            self::story(...),
            $this->rows(self::STORIES . Times::column('published_at') . " FROM edition_stories $where", $values),
        );
    }

    /** @param array<array-key, mixed> $row */
    private static function story(array $row): Story
    {
        $id = self::text($row, 'id');
        $section = Section::tryFrom(self::text($row, 'section'));
        if ($id === '' || $section === null) {
            throw new RuntimeException('A stored story is none');
        }
        $papers = [];
        foreach (self::json($row, 'papers') as $paper) {
            if (is_array($paper)) {
                $papers[] = new Paper(
                    self::text($paper, 'source'),
                    self::text($paper, 'title'),
                    self::text($paper, 'url'),
                );
            }
        }

        return new Story($id, self::text($row, 'day'), new Headline(
            $section,
            self::text($row, 'title'),
            self::text($row, 'summary'),
            self::text($row, 'source'),
            is_string($row['url'] ?? null) ? $row['url'] : null,
            Times::read($row['published_at'] ?? null),
            $papers,
        ), Choice::tryFrom(self::text($row, 'choice')));
    }

    /** @param array<array-key, mixed> $row */
    private static function text(array $row, string $name): string
    {
        return is_string($row[$name] ?? null) ? $row[$name] : '';
    }

    /**
     * @param array<array-key, mixed> $row
     * @return array<array-key, mixed>
     */
    private static function json(array $row, string $name): array
    {
        try {
            $data = json_decode(self::text($row, $name), true);
        } catch (JsonException $exception) {
            throw new RuntimeException("A stored edition has $name that is no JSON", 0, $exception);
        }

        return is_array($data) ? $data : [];
    }

    /**
     * @param list<string> $values
     * @return list<array<array-key, mixed>>
     */
    private function rows(string $sql, array $values): array
    {
        try {
            $query = $this->pdo->prepare($sql);
            $query->execute($values);

            return array_values(array_filter($query->fetchAll(PDO::FETCH_ASSOC), is_array(...)));
        } catch (PDOException $exception) {
            throw new RuntimeException('The editions could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
