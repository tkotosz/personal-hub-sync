<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\AddFeed\AddFeed;
use App\Application\AddFeed\Data\NewFeed;
use App\Application\FetchSource\FetchSource;
use App\Application\FindDueSources\Data\DueSources;
use App\Application\FindDueSources\FindDueSources;
use App\Domain\ItemLink;
use App\Domain\Source;
use App\Domain\SourceNotFound;
use App\Infrastructure\InMemory\InMemoryFeeds;
use App\Presentation\Cli\Worker\Fetches;
use App\Tests\Support\TestClock;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test: the worker's schedule, a stand-in in place of finding the sources due. It checks the
 * schedule's own work: looked at once a minute, each source due fetched (the feeds read show it),
 * and a look that breaks, or a source gone since, leaving the schedule to go on.
 */
final class FetchesTest extends TestCase
{
    public function testEachSourceDueIsFetchedOnceAMinute(): void
    {
        $container = TestContainer::create();
        $telex = self::added($container, 'telex');
        $hvg = self::added($container, 'hvg');
        $fetches = self::fetches($container, [
            FindDueSources::class => StandIn::giving(new DueSources([$telex, $hvg])),
        ]);
        $clock = $container->get(TestClock::class);
        $feeds = $container->get(InMemoryFeeds::class);

        $first = $fetches->due(null);
        self::assertSame(['https://telex.example/rss', 'https://hvg.example/rss'], $feeds->read);

        $clock->pass(59);
        self::assertSame($first, $fetches->due($first), 'not a minute yet');
        self::assertSame(2, self::readCount($feeds));

        $clock->pass(1);
        self::assertEquals($clock->now(), $fetches->due($first));
        self::assertSame(4, self::readCount($feeds));
    }

    public function testALookThatBreaksIsTriedAgainAMinuteLater(): void
    {
        $container = TestContainer::create();
        $fetches = self::fetches($container, [
            FindDueSources::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'FindDue')),
        ]);

        self::assertEquals($container->get(TestClock::class)->now(), $fetches->due(null));
    }

    public function testASourceGoneSinceIsLeftAlone(): void
    {
        $container = TestContainer::create();
        $telex = self::added($container, 'telex');
        $fetches = self::fetches($container, [
            FindDueSources::class => StandIn::giving(new DueSources([$telex])),
            FetchSource::class => StandIn::giving(new SourceNotFound($telex->id)),
        ]);

        self::assertEquals($container->get(TestClock::class)->now(), $fetches->due(null));
    }

    /** How many feeds were read so far. */
    private static function readCount(InMemoryFeeds $feeds): int
    {
        return count($feeds->read);
    }

    private static function added(Container $container, string $name): Source
    {
        $source = $container->get(Pipelines::class)
            ->run(AddFeed::class, new NewFeed($name, "https://$name.example/rss", ItemLink::Link, 1800, 200));

        return $source instanceof Source ? $source : throw new LogicException("$name was not added");
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function fetches(Container $container, array $standIns): Fetches
    {
        return new Fetches(
            new Pipelines($container)->with($standIns),
            $container->get(TestClock::class),
            $container->get(LoggerInterface::class),
        );
    }
}
