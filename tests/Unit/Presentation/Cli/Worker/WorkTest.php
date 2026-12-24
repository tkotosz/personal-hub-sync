<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Cli\Worker;

use AMQPChannel;
use App\Presentation\Cli\Worker\FailedRounds;
use App\Presentation\Cli\Worker\Fetches;
use App\Presentation\Cli\Worker\Morning;
use App\Presentation\Cli\Worker\Work;
use App\Presentation\Cli\Worker\WorkerInput;
use App\Tests\Support\TestClock;
use App\Tests\TestContainer;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;
use Turnout\Console\Outcome;
use Turnout\Pipelines;

use function Safe\putenv;

/** Each of the service's workers with the database gone: no work tried, and an end after the limit. */
final class WorkTest extends TestCase
{
    private const array WORKERS = ['DISCOVERY_WORKER', 'TMDB_WORKER', 'YOUTUBE_WORKER'];

    protected function tearDown(): void
    {
        foreach (self::WORKERS as $variable) {
            putenv($variable);
        }
    }

    #[DataProvider('workers')]
    public function testAWorkerEndsAfterTheLimitOfRoundsWithoutADatabase(?string $variable): void
    {
        if ($variable !== null) {
            putenv("$variable=1");
        }
        $pdo = self::createStub(PDO::class);
        $pdo->method('query')->willThrowException(new PDOException('no connection to the server'));
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };
        $container = TestContainer::create();
        $fetches = new Fetches($container->get(Pipelines::class), $container->get(TestClock::class), $logger);
        $morning = new Morning($container->get(Pipelines::class), $logger);
        $work = new Work($pdo, self::createStub(AMQPChannel::class), $fetches, $morning, $logger);

        $rounds = $work(new WorkerInput(pause: 0));
        $reported = 0;
        // bounded: a worker that never gives up fails the test instead of hanging it
        while ($rounds->valid() && $reported < 2 * FailedRounds::LIMIT) {
            ++$reported;
            $rounds->next();
        }

        self::assertFalse($rounds->valid(), 'the worker ended');
        self::assertSame(FailedRounds::LIMIT - 1, $reported);
        self::assertSame(Outcome::FAILURE, $rounds->getReturn()->code);
        self::assertSame([
            ...array_fill(0, FailedRounds::LIMIT, 'Database unreachable, round skipped: {message}'),
            'Worker rounds failed in a row: stopping, to start again with new connections',
        ], $logger->messages);
    }

    /** @return iterable<string, array{?string}> */
    public static function workers(): iterable
    {
        yield 'the main worker' => [null];
        foreach (self::WORKERS as $variable) {
            yield $variable => [$variable];
        }
    }
}
