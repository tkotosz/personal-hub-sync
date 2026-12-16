<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `sync_…`, read from the
 * database at each scrape: the events waiting in the outbox (an outbox that does not drain means
 * the worker or the broker is down; the platform's alert reads it), the sources and the items kept,
 * and the sources on whose fetches fail.
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP sync_outbox_pending Events recorded and not yet sent to the broker.',
            '# TYPE sync_outbox_pending gauge',
            'sync_outbox_pending ' . $this->count('outbox'),
            '# HELP sync_sources_total Sources followed.',
            '# TYPE sync_sources_total gauge',
            'sync_sources_total ' . $this->count('sources'),
            '# HELP sync_sources_failing Sources switched on whose fetches fail.',
            '# TYPE sync_sources_failing gauge',
            'sync_sources_failing ' . $this->count('sources WHERE enabled AND failing_since IS NOT NULL'),
            '# HELP sync_items_total Items kept.',
            '# TYPE sync_items_total gauge',
            'sync_items_total ' . $this->count('items'),
        ]) . "\n";
    }

    /** @param 'outbox'|'sources'|'items'|'sources WHERE enabled AND failing_since IS NOT NULL' $table */
    private function count(string $table): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM $table");

        return $count === false ? 0 : (int) $count->fetchColumn();
    }
}
