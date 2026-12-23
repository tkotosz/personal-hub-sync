<?php

declare(strict_types=1);

namespace App\Infrastructure\Tmdb;

use App\Domain\Calendar;
use App\Domain\FetchProblem;
use App\Domain\Tmdb;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDate;

use function Safe\json_decode;
use function Safe\json_encode;

final readonly class PostgresTmdb implements Tmdb
{
    public function __construct(private PDO $pdo, private TmdbClient $client, private ClockInterface $clock)
    {
    }

    private function monday(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('Europe/Budapest'))->modify('monday this week');
    }

    public function refresh(): ?FetchProblem
    {
        if (!$this->pdo->inTransaction()) {
            throw new RuntimeException('Calendar refresh requires a worker transaction');
        }
        $check = $this->pdo->prepare('SELECT max(retry_at) FROM cinema_calendars WHERE retry_at > now()');
        $check->execute();
        $retry = $check->fetchColumn();
        if (is_string($retry)) {
            return new FetchProblem('TMDB rate limit.', "Retry after $retry.");
        }
        $problem = null;
        foreach ($this->client->fetch($this->monday()) as $region => $films) {
            if ($films instanceof FetchProblem) {
                $problem = $films;
                $this->pdo->prepare(
                    'UPDATE cinema_calendars SET failed = true, retry_at = to_timestamp(?) WHERE region = ?',
                )->execute([$this->client->retryAt, $region]);
            } else {
                $this->pdo->prepare(
                    'UPDATE cinema_calendars SET failed = false, retry_at = null, films = ?,'
                    . ' refreshed_at = ? WHERE region = ?',
                )->execute([json_encode($films), $this->clock->now()->format('c'), $region]);
            }
        }
        return $problem;
    }

    public function calendar(string $region): Calendar
    {
        $query = $this->pdo->prepare('SELECT * FROM cinema_calendars WHERE region = ?');
        $query->execute([$region]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !is_string($row['films'] ?? null)) {
            throw new RuntimeException('Calendar missing');
        }
        $at = is_string($row['refreshed_at'] ?? null) ? new SafeDate($row['refreshed_at']) : null;
        $failed = (bool) ($row['failed'] ?? false);
        $start = $this->monday()->format('Y-m-d');
        /** @var list<array{day:string}> $films */
        $films = json_decode($row['films'], true);

        return new Calendar(
            array_values(array_filter($films, static fn (array $film): bool => $film['day'] >= $start)),
            $at,
            $failed,
            $at !== null && ($failed || $at < $this->clock->now()->modify('-25 hours')),
            Tmdb::SOURCE_ID,
        );
    }
}
