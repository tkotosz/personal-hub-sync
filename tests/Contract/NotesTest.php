<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListNotes\ReadModel\ListedNotes;
use App\Domain\Notes;
use App\Domain\NoteText;
use App\Infrastructure\InMemory\InMemoryNotes;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresNotes;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;

/**
 * A contract test: the same cases for the in-memory notes the application tests use and the
 * PostgreSQL ones the service runs on. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test`
 * sets it to the service's own database): each case in a schema of its own, dropped after it.
 */
final class NotesTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): (Notes&ListedNotes)}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryNotes => new InMemoryNotes()];
        yield 'PostgreSQL' => [static fn (): PostgresNotes => self::postgres()];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): (Notes&ListedNotes) $adapter */
    #[DataProvider('adapters')]
    public function testNotesAreListedNewestFirstAPageAtATime(Closure $adapter): void
    {
        $notes = $adapter();
        $first = $notes->add(self::text('first'), new DateTimeImmutable('2026-12-13T20:00:00.001Z'));
        $second = $notes->add(self::text('second'), new DateTimeImmutable('2026-12-13T20:00:00.002Z'));
        $third = $notes->add(self::text('third'), new DateTimeImmutable('2026-12-13T20:00:00.003Z'));

        $page = $notes->page(2, null);
        self::assertSame([$third->id, $second->id], array_map(static fn ($n) => $n->id, $page->notes));
        self::assertTrue($page->hasNextPage);
        self::assertSame(3, $page->totalCount);

        $rest = $notes->page(2, $second->id);
        self::assertSame([$first->id], array_map(static fn ($n) => $n->id, $rest->notes));
        self::assertFalse($rest->hasNextPage);
        self::assertSame('first', $rest->notes[0]->text->asString());
        self::assertSame('2026-12-13T20:00:00.001', $rest->notes[0]->createdAt->format('Y-m-d\TH:i:s.v'));
        self::assertNull($rest->notes[0]->acknowledgedAt);
    }

    /** @param Closure(): (Notes&ListedNotes) $adapter */
    #[DataProvider('adapters')]
    public function testANoteIsAcknowledgedOnce(Closure $adapter): void
    {
        $notes = $adapter();
        $note = $notes->add(self::text('a note'), new DateTimeImmutable('2026-12-13T20:00:00Z'));

        self::assertTrue($notes->acknowledge($note->id, new DateTimeImmutable('2026-12-13T20:00:01Z')));
        self::assertFalse($notes->acknowledge($note->id, new DateTimeImmutable('2026-12-13T20:00:02Z')));
        self::assertFalse($notes->acknowledge('01a27107-0000-7000-8000-000000000000', new DateTimeImmutable()));
        $acknowledged = $notes->page(1, null)->notes[0]->acknowledgedAt;
        self::assertSame('2026-12-13T20:00:01', $acknowledged?->format('Y-m-d\TH:i:s'));
    }

    public function testANoteAddedInsideAnOpenTransactionJoinsIt(): void
    {
        $notes = self::postgres();
        $pdo = self::$pdo ?? throw new LogicException('no PostgreSQL');
        $pdo->beginTransaction();
        $notes->add(self::text('inside'), new DateTimeImmutable('2026-12-13T20:00:00Z'));
        self::assertTrue($pdo->inTransaction(), 'the open transaction is still open');
        $pdo->rollBack();

        self::assertSame(0, $notes->page(10, null)->totalCount, 'rolled back with the transaction it joined');
    }

    private static function text(string $text): NoteText
    {
        $note = NoteText::from($text);

        return $note instanceof NoteText ? $note : throw new LogicException("$text is no note");
    }

    private static function postgres(): PostgresNotes
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return new PostgresNotes(self::$pdo, new EventRecorder(new PdoOutbox(self::$pdo), 'sync'));
    }
}
