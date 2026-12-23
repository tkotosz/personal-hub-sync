<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Application\ListExports\ReadModel\ExportPage;
use App\Application\ListExports\ReadModel\ListedExports;
use App\Application\ListItems\ReadModel\ItemPage;
use App\Application\ListItems\ReadModel\ListedItems;
use App\Application\ListSources\ReadModel\ListedSource;
use App\Application\ListSources\ReadModel\ListedSources;
use App\Application\ListSources\ReadModel\SourcePage;
use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Dom\Element;
use Dom\HTMLDocument;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Exception;
use InvalidArgumentException;
use JsonException;
use LogicException;
use Normalizer;
use PDO;
use PDOException;
use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;
use Psr\Clock\ClockInterface;
use RuntimeException;
use stdClass;
use Throwable;
use Turnout\Pipeline\DomainError;
use Uri\WhatWg\Url;

/**
 * The layers keep to themselves, checked by PHPStan (phpat; registered in phpstan.dist.neon).
 * The domain, the application and the adapters may use only what is listed for them: a package
 * or a class of PHP's that isn't listed fails, on purpose (add it here when a layer needs it).
 * The ways in (HTTP and the console) don't use each other. The service consumes no events, so it
 * has no events' way in.
 */
final class Layers
{
    public function testTheDomainUsesOnlyItself(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Domain'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Domain'),
                Selector::inNamespace('Tkotosz\NoThrow'),
                Selector::classname(RuntimeException::class),
                Selector::classname(DateTimeImmutable::class),
                Selector::classname(DateTimeZone::class),
                // a title's accents taken off (AnimeTitles)
                Selector::classname(Normalizer::class),
                // an enum's values (SourceKind)
                Selector::classname(BackedEnum::class),
                // a value that can't be made (InvalidText) is a domain error, as the pipeline knows them
                Selector::classname(DomainError::class),
            )
            ->because('the domain is what the other layers build on');
    }

    public function testTheApplicationUsesOnlyTheDomainAndThePipeline(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Application'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Domain'),
                Selector::inNamespace('App\Application'),
                Selector::inNamespace('Turnout\Pipeline'),
                Selector::inNamespace('Tkotosz\NoThrow'),
                Selector::classname(RuntimeException::class),
                Selector::classname(DateTimeImmutable::class),
                // the time, from the clock the container gives
                Selector::classname(ClockInterface::class),
            )
            ->because('a use case takes a command and gives a domain result; it knows no way in, no adapter');
    }

    public function testTheAdaptersUseOnlyTheDomain(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Infrastructure'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Domain'),
                Selector::inNamespace('App\Infrastructure'),
                // the read models they implement, each listed
                Selector::classname(ListedSources::class),
                Selector::classname(ListedSource::class),
                Selector::classname(SourcePage::class),
                Selector::classname(ListedItems::class),
                Selector::classname(ItemPage::class),
                Selector::classname(ListedExports::class),
                Selector::classname(ExportPage::class),
                // the IMDb login, from the connections service (the SDK's client); IMDb's pauses
                Selector::inNamespace('PersonalHub\Sdk\Connections'),
                Selector::classname(Closure::class),
                Selector::classname(LogicException::class),
                // the cinema schedule and Teletál's menus, Excel files
                Selector::inNamespace('PhpOffice\PhpSpreadsheet'),
                // feeds read from the web and parsed (no entity expanded, nothing loaded while parsing)
                Selector::inNamespace('Symfony\Contracts\HttpClient'),
                Selector::classname(DOMDocument::class),
                Selector::classname(DOMElement::class),
                Selector::classname(DOMNode::class),
                Selector::classname(DOMXPath::class),
                // Teletál's page for a dish, read with CSS selectors; its photos' addresses; its texts without accents
                Selector::classname(HTMLDocument::class),
                Selector::classname(Element::class),
                Selector::classname(Url::class),
                Selector::classname(Normalizer::class),
                Selector::classname(Exception::class),
                // an event's data: an empty object for no fields
                Selector::classname(stdClass::class),
                Selector::classname(JsonException::class),
                // the database, the events it records with a change, the request's correlation id
                Selector::classname(ClockInterface::class),
                Selector::classname(PDO::class),
                Selector::classname(PDOException::class),
                Selector::inNamespace('Tkotosz\CloudEventsOutbox'),
                Selector::inNamespace('PersonalHub\Sdk\Correlation'),
                Selector::inNamespace('Safe'),
                Selector::classname(RuntimeException::class),
                Selector::classname(InvalidArgumentException::class),
                Selector::classname(Throwable::class),
                Selector::classname(DateTimeImmutable::class),
                Selector::classname(DateTimeZone::class),
            )
            ->because('an adapter implements a domain interface or a read model; the container picks it');
    }

    public function testTheHttpWayInKnowsNothingOfTheOthers(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Presentation\Http'))
            ->shouldNot()
            ->dependOn()
            ->classes(
                Selector::inNamespace('Symfony\Component\Console'),
                Selector::inNamespace('Turnout\Console'),
                Selector::inNamespace('App\Presentation\Cli'),
            )
            ->because('each way in stands on its own');
    }

    public function testTheConsoleWayInKnowsNothingOfHttp(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Presentation\Cli'))
            ->shouldNot()
            ->dependOn()
            ->classes(
                Selector::inNamespace('Psr\Http'),
                Selector::inNamespace('Turnout\Http'),
                Selector::inNamespace('App\Presentation\Http'),
            )
            ->because('each way in stands on its own');
    }
}
