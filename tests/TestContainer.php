<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\ListNotes\ReadModel\ListedNotes;
use App\Domain\Notes;
use App\Infrastructure\InMemory\InMemoryNotes;
use PDO;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * notes in place of PostgreSQL, and an SQLite database in memory with the service's tables for what
 * reads the database directly (health, metrics): what the application tests (Behat calls
 * `create()` for each scenario, behat.php), the port tests and the end-to-end tests run on. No
 * broker: nothing here sends or takes events.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $notes = new InMemoryNotes();

        return Kernel::boot(dirname(__DIR__), [
            InMemoryNotes::class => $notes,
            Notes::class => $notes,
            ListedNotes::class => $notes,
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE notes (id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');

        return $pdo;
    }
}
