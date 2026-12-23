<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use App\Application\FetchSource\Data\Fetched;
use App\Application\FetchSource\FetchSource;
use App\Application\FindDueSources\Data\DueQuery;
use App\Application\FindDueSources\FindDueSources;
use App\Application\ListSources\ReadModel\ListedSource;
use App\Application\Shared\ById;
use App\Application\ShowSource\ShowSource;
use App\Domain\Source;
use App\Domain\SourceKind;
use App\Domain\SourceNotFound;
use DateTimeImmutable;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The worker's schedule, looked at once a minute: the sources due (on, and their interval passed
 * since their last fetch) fetched one after another, each in a run of its own, so one that breaks
 * is a failed run of its own and the others go on. A fetch that fails out there (the site down,
 * the feed gone) is no failed run: the source's status keeps the problem, and it is logged as a
 * warning. The last look is the caller's to keep.
 */
final readonly class Fetches
{
    private const int EVERY = 60;

    public function __construct(
        private Pipelines $pipelines,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param ?DateTimeImmutable $lastRun when the fetches were last looked at
     * @return DateTimeImmutable when they were last looked at, after this call
     */
    public function due(
        ?DateTimeImmutable $lastRun,
        ?PDO $discovery = null,
        ?PDO $tmdb = null,
        ?PDO $worker = null,
        ?PDO $youtube = null,
    ): DateTimeImmutable {
        $now = $this->clock->now();
        if ($lastRun !== null && $now->getTimestamp() - $lastRun->getTimestamp() < self::EVERY) {
            return $lastRun;
        }
        $due = $this->pipelines->run(FindDueSources::class, new DueQuery());
        if ($due instanceof BrokenPipe) {
            $this->logger->error('The sources due could not be found: {message}', [
                'message' => $due->exception->getMessage(),
                'exception' => $due->exception,
            ]);

            return $now;
        }
        if ($tmdb !== null) {
            // Expire old snapshots even when the owner switches scheduling off.
            $tmdb->exec("UPDATE cinema_calendars SET films = '[]' WHERE films <> '[]'"
                . " AND refreshed_at < now() - interval '31 days'");
        }
        foreach ($due->sources as $source) {
            if ($youtube !== null || $source->kind === SourceKind::YouTube) {
                if ($youtube !== null && $source->kind === SourceKind::YouTube) {
                    $this->scan($source, $youtube);
                }
                continue;
            }
            if ($tmdb !== null || $source->kind === SourceKind::Tmdb) {
                if ($tmdb !== null && $source->kind === SourceKind::Tmdb) {
                    $this->scan($source, $tmdb);
                }
                continue;
            }
            if ($source->kind === SourceKind::Discovery) {
                if ($discovery !== null) {
                    $this->scan($source, $discovery);
                }
                continue;
            }
            if ($discovery !== null) {
                continue;
            }
            if (
                in_array(
                    $source->kind,
                    [SourceKind::Goodreads, SourceKind::HuCinema, SourceKind::Anime, SourceKind::Movies,
                        SourceKind::Manga, SourceKind::Teletal],
                    true,
                )
                && $worker !== null
            ) {
                $this->scan($source, $worker);
                continue;
            }
            $this->log($source, $this->pipelines->run(FetchSource::class, new ById($source->id)));
        }

        return $now;
    }

    private function scan(Source $source, PDO $pdo): void
    {
        $pdo->beginTransaction();
        try {
            $recheck = in_array($source->kind, [SourceKind::Goodreads, SourceKind::YouTube], true);
            $lock = $pdo->prepare(
                $recheck ? 'SELECT 1 FROM sources WHERE id = ? FOR UPDATE SKIP LOCKED'
                : 'SELECT 1 FROM sources WHERE id = ? AND (fetch_asked OR (enabled AND'
                . " (last_fetch_at IS NULL OR last_fetch_at + fetch_every_seconds * interval '1 second' <= now())))"
                . ' FOR UPDATE SKIP LOCKED',
            );
            $lock->execute([$source->id]);
            if ($lock->fetchColumn() === false) {
                return;
            }
            if ($recheck) {
                // Recheck the schedule after locking. Another worker may already have fetched it.
                $latest = $this->pipelines->run(ShowSource::class, new ById($source->id));
                if ($latest instanceof BrokenPipe) {
                    $this->log($source, $latest);
                    return;
                }
                if (!$latest instanceof ListedSource || !$latest->source->isDueAt($this->clock->now())) {
                    return;
                }
            }
            $result = $this->pipelines->run(FetchSource::class, new ById($source->id));
            $this->log($source, $result);
            if ($result instanceof Fetched) {
                $pdo->commit();
            }
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    private function log(Source $source, Fetched|SourceNotFound|BrokenPipe $result): void
    {
        $name = $source->name->asString();
        match (true) {
            $result instanceof BrokenPipe => $this->logger->error('Fetching {source} failed: {message}', [
                'source' => $name,
                'message' => $result->exception->getMessage(),
                'exception' => $result->exception,
            ]),
            $result instanceof SourceNotFound => null, // deleted since it was found due
            $result->problem !== null => $this->logger->warning('Fetching {source} failed out there: {message}', [
                'source' => $name,
                'message' => $result->problem->message,
            ]),
            $result->newItems === [] => null,
            default => $this->logger->info('Fetched {source}', [
                'source' => $name,
                'newItems' => count($result->newItems),
                'announced' => $result->announced,
            ]),
        };
    }
}
