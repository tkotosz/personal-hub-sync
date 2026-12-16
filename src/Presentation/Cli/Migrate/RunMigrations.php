<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Migrate;

use PDO;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Database\Migrations;

/** The migrations not run yet, run. The service consumes no events, so it declares no queue. A database that is down throws. */
final readonly class RunMigrations
{
    public function __construct(private PDO $pdo)
    {
    }

    public function __invoke(NoInput $input): Outcome
    {
        $ran = new Migrations($this->pdo, dirname(__DIR__, 4) . '/migrations')->run();

        return Outcome::text($ran === [] ? 'No migration to run' : 'Ran: ' . implode(', ', $ran));
    }
}
