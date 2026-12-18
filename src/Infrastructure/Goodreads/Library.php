<?php

declare(strict_types=1);

namespace App\Infrastructure\Goodreads;

use App\Domain\FetchProblem;
use App\Domain\Goodreads;
use App\Domain\IncomingExport;
use App\Domain\IncomingExports;
use App\Domain\Source;
use App\Infrastructure\Uuid7;
use Closure;
use PDO;
use Psr\Clock\ClockInterface;

/** The worker holds the source row lock. Journal generation separately so a rollback can resume it. */
final readonly class Library implements Goodreads
{
    /** @param Closure(): PDO $journal */
    public function __construct(
        private HttpGoodreads $http,
        private Closure $journal,
        private ClockInterface $clock,
    ) {
    }

    /** @phpstan-impure */
    public function library(Source $source): IncomingExports|FetchProblem
    {
        $problem = $this->http->open();
        if ($problem !== null) {
            return $problem;
        }
        $db = ($this->journal)();
        $read = $db->prepare("SELECT id,phase, started_at < now() - interval '24 hours' AS expired FROM goodreads_job");
        $read->execute();
        $row = $read->fetch(PDO::FETCH_ASSOC);
        $id = is_array($row) && is_string($row['id']) ? $row['id'] : '';
        $phase = is_array($row) ? $row['phase'] : null;
        if ($id === '' || $id === ($source->state['job'] ?? null) || $phase === 'failed') {
            $id = Uuid7::at($this->clock->now());
            $db->prepare("INSERT INTO goodreads_job (id, phase) VALUES (?, 'starting')"
                . " ON CONFLICT (singleton) DO UPDATE SET id = excluded.id, phase = 'starting', started_at = now()")
                ->execute([$id]);
            $problem = $this->http->start();
            if ($problem !== null) {
                $db->exec("UPDATE goodreads_job SET phase = 'failed'");
                return $problem;
            }
            $phase = 'accepted';
            $db->exec("UPDATE goodreads_job SET phase = 'accepted'");
        } elseif ($phase === 'starting' || $row['expired'] === true) {
            $db->exec("UPDATE goodreads_job SET phase = 'failed'");
            return new FetchProblem('Unconfirmed Goodreads job', 'Check the site before a new export.', true);
        }
        $csv = $this->http->download($phase === 'pending', static function () use ($db): void {
            $db->exec("UPDATE goodreads_job SET phase = 'pending'");
        });
        if ($csv instanceof FetchProblem) {
            $db->exec("UPDATE goodreads_job SET phase = 'failed' WHERE phase = 'accepted'");
            return $csv;
        }
        $summary = LibraryCsv::summary($csv);
        if ($summary === null) {
            $db->exec("UPDATE goodreads_job SET phase = 'failed'");
            return HttpGoodreads::invalid();
        }
        $export = new IncomingExport(
            'library',
            $csv,
            $summary['rows'],
            $summary['digest'] !== ($source->state['digest'] ?? null),
        );
        return new IncomingExports([$export], ['digest' => $summary['digest'], 'job' => $id]);
    }
}
