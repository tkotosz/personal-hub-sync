<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\GiveMeaning\GiveMeaning;
use App\Application\MakeEdition\Data\EditionTurn;
use App\Application\MakeEdition\Error\NothingDue;
use App\Application\MakeEdition\MakeEdition;
use App\Domain\Edition\MeaningState;
use App\Infrastructure\InMemory\InMemoryEditions;
use App\Presentation\Cli\Worker\Morning;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/** A port test: the worker's look at the morning edition. */
final class MorningTest extends TestCase
{
    public function testTheEditionIsMadeWhenItIsTime(): void
    {
        $container = TestContainer::create();
        $morning = new Morning($container->get(Pipelines::class), new NullLogger());

        $morning->look();
        $morning->look();

        // the tests' clock stands at 9:00 in Budapest; there was nothing to tell of
        self::assertSame(['2026-12-16'], $container->get(InMemoryEditions::class)->days(10));
        self::assertSame([], $container->get(InMemoryEditions::class)->told);
    }

    public function testMeaningsThatBreakAreAsNoAnswer(): void
    {
        $make = StandIn::giving(new NothingDue());
        new Morning(new Pipelines(TestContainer::create())->with([
            GiveMeaning::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'Embed')),
            MakeEdition::class => $make,
        ]), new NullLogger())->look();

        self::assertEquals(new EditionTurn(MeaningState::NoAnswer), $make->received());
    }
}
