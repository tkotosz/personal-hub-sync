<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use AMQPChannel;
use DateTimeImmutable;
use Generator;
use OpenTelemetry\Context\Context;
use PDO;
use PDOException;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpPublisher;
use Tkotosz\CloudEventsOutbox\Pdo\OutboxRelay;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;

/**
 * The worker's rounds, until asked to stop: the outbox sent to the broker, then, once a minute, the
 * sources due fetched (`Fetches`) and the morning edition seen to (`Morning`). The service consumes
 * no events. A round that fails is logged and the next one tries again (a broker restarting, a
 * database busy). After each round it reports, so a stop (Ctrl+C, SIGTERM from `docker stop`) ends it between rounds.
 */
final readonly class Work
{
    public function __construct(
        private PDO $pdo,
        private AMQPChannel $channel,
        private Fetches $fetches,
        private Morning $morning,
        private LoggerInterface $logger,
    ) {
    }

    /** @return Generator<int, Round, mixed, Outcome> */
    #[Effects]
    public function __invoke(WorkerInput $input): Generator
    {
        $relay = new OutboxRelay($this->pdo, new AmqpPublisher($this->channel));
        $failed = new FailedRounds();
        $lastRun = null;
        for ($round = 1;; ++$round) {
            $answers = $this->databaseAnswers();
            $sent = $answers ? $this->sent($relay) : null;
            if ($sent === null && $failed->oneMore()) {
                $this->logger->error('Worker rounds failed in a row: stopping, to start again with new connections', [
                    'rounds' => $failed->inARow(),
                ]);

                return Outcome::failure(
                    "{$failed->inARow()} rounds failed in a row: stopping, so the container starts again with new"
                    . ' connections',
                );
            }
            if ($sent !== null) {
                $failed->none();
            }
            if ($answers && !$input->once) {
                $lastRun = $this->fetchesDue($lastRun);
            }
            if ($input->once || (yield from Ask::for(new Round($round, $sent ?? 0))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $round rounds");
            }
            if (($sent ?? 0) === 0) {
                sleep($input->pause);
            }
        }
    }

    /**
     * Whether the database answers, asked before a round's work. While it restarts (a platform
     * deploy can recreate it) the look for sources due would break and be kept as a failed run, and
     * "Something broke" would page for a restart. A round skipped counts as failed (FailedRounds):
     * the connection stays broken in this process, so after LIMIT of them the worker starts again
     * with a new one, the workers that send no events included.
     */
    private function databaseAnswers(): bool
    {
        $scope = Context::getRoot()->activate();
        try {
            $this->pdo->query('SELECT 1');

            return true;
        } catch (PDOException $exception) {
            $this->logger->warning(
                'Database unreachable, round skipped: {message}',
                ['message' => $exception->getMessage()],
            );

            return false;
        } finally {
            $scope->detach();
        }
    }

    /**
     * The outbox sent, by the main worker only: the discovery, TMDB and YouTube workers just fetch.
     *
     * @return int|null how many events it sent; null when the round failed
     */
    private function sent(OutboxRelay $relay): ?int
    {
        $fetchesOnly = getenv('DISCOVERY_WORKER') === '1' || getenv('TMDB_WORKER') === '1'
            || getenv('YOUTUBE_WORKER') === '1';

        return $fetchesOnly ? 0 : $this->round($relay);
    }

    /**
     * A round on the root context: its spans (the outbox's queries) start traces of their own, and
     * its log lines name no trace. The worker's run has a span too (the container's Observer), open
     * as long as the worker runs: a round inside it would make the worker's whole life one trace.
     *
     * @return int|null how many events it sent; null when the round failed
     */
    private function round(OutboxRelay $relay): ?int
    {
        $scope = Context::getRoot()->activate();
        try {
            return $this->send($relay);
        } finally {
            $scope->detach();
        }
    }

    /**
     * The fetches that are due, on the root context too, as a round: each fetch's run starts a
     * trace of its own.
     *
     * @param ?DateTimeImmutable $lastRun when the fetches were last looked at
     * @return DateTimeImmutable when they were last looked at, after this call
     */
    private function fetchesDue(?DateTimeImmutable $lastRun): DateTimeImmutable
    {
        $scope = Context::getRoot()->activate();
        try {
            if (getenv('YOUTUBE_WORKER') === '1') {
                return $this->fetches->due($lastRun, youtube: $this->pdo);
            }
            if (getenv('TMDB_WORKER') === '1') {
                return $this->fetches->due($lastRun, null, $this->pdo);
            }
            $discovery = getenv('DISCOVERY_WORKER') === '1' ? $this->pdo : null;
            $looked = $this->fetches->due($lastRun, $discovery, worker: $this->pdo);
            if ($discovery === null && $looked !== $lastRun) {
                $this->morning->look();
            }

            return $looked;
        } finally {
            $scope->detach();
        }
    }

    /** @return int|null how many events it sent; null when the round failed */
    private function send(OutboxRelay $relay): ?int
    {
        try {
            // at most 100 a round, so a stop never waits long
            $sent = $relay->relay(100);
        } catch (Throwable $exception) {
            $this->logger->error(
                'A worker round failed: {message}',
                ['message' => $exception->getMessage(), 'exception' => $exception],
            );

            return null;
        }
        if ($sent > 0) {
            $this->logger->info('Worker round', ['sent' => $sent]);
        }

        return $sent;
    }
}
