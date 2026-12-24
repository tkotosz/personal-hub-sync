<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use App\Application\GiveMeaning\Data\MeaningsGiven;
use App\Application\GiveMeaning\Data\MeaningTurn;
use App\Application\GiveMeaning\GiveMeaning;
use App\Application\MakeEdition\Data\EditionTurn;
use App\Application\MakeEdition\MakeEdition;
use App\Domain\Edition\Edition;
use App\Domain\Edition\MeaningState;
use Psr\Log\LoggerInterface;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The main worker's part in the morning edition, after each look at the sources due: the articles that came get their
 * meaning, and the edition is made when it is time. What breaks is logged and tried again a minute later.
 */
final readonly class Morning
{
    public function __construct(private Pipelines $pipelines, private LoggerInterface $logger)
    {
    }

    public function look(): void
    {
        $given = $this->pipelines->run(GiveMeaning::class, new MeaningTurn());
        if ($given instanceof BrokenPipe) {
            $this->broke('The articles got no meaning: {message}', $given);
        }
        $edition = $this->pipelines->run(MakeEdition::class, new EditionTurn(
            $given instanceof MeaningsGiven ? $given->state : MeaningState::NoAnswer,
        ));
        if ($edition instanceof BrokenPipe) {
            $this->broke('The edition could not be made: {message}', $edition);
        } elseif ($edition instanceof Edition) {
            $this->logger->info('Made the edition of {day}', [
                'day' => $edition->day,
                'stories' => count($edition->headlines),
                'found' => $edition->found,
            ]);
        }
    }

    private function broke(string $message, BrokenPipe $broken): void
    {
        $this->logger->error($message, [
            'message' => $broken->exception->getMessage(),
            'exception' => $broken->exception,
        ]);
    }
}
