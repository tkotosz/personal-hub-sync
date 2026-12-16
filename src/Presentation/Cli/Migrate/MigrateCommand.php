<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Migrate;

use Turnout\Console\Command;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\SomethingBroke;
use Turnout\Pipeline\Pipeline;

/**
 * `db:migrate`: what the `-migrate` container runs before the service starts: the database's
 * migrations (`migrations/*.sql`, each once).
 */
#[Command('db:migrate', 'Runs the database migrations')]
final readonly class MigrateCommand
{
    /** @return Pipeline<NoInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NoInput::class, 'Migrate command')
            ->pipe(RunMigrations::class)
            ->pipeError(SomethingBroke::class);
    }
}
