<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Anime;
use App\Domain\AnimeTitles;
use App\Domain\ReleaseName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** Which anime a name is: the ways titles differ, and when nothing is said. Made-up anime. */
final class AnimeTitlesTest extends TestCase
{
    /** @return iterable<string, array{string, ?int}> */
    public static function names(): iterable
    {
        yield 'its title' => ['Hoshi no Minato', 1];
        yield 'other punctuation and case' => ['HOSHI no Minato!', 1];
        yield 'another name of it' => ['Harbor Stars', 1];
        yield 'an accent' => ['Cafe Lune', 2];
        yield 'a season counted another way' => ['Garasu Suisei S2', 3];
        yield 'no season' => ['Garasu Suisei', 3];
        yield 'a season in Roman numbers' => ['Kumo no Fune S3', 4];
        yield 'no subtitle' => ['Suishou no Hana', 5];
        yield 'the series rather than its short clips' => ['Tetsu no Niwa', 7];
        yield 'two series that fit' => ['Yuki Machi', null];
        yield 'one that ended long ago' => ['Furui Uta', null];
        yield 'one that starts in months' => ['Atarashii Uta', null];
        yield 'one without a date' => ['Itsuka no Uta', null];
        yield 'too short to tell without its subtitle' => ['Umi', null];
        yield 'nothing known' => ['Nowhere', null];
        yield 'no letters at all' => ['☆', null];
    }

    #[DataProvider('names')]
    public function testANameIsAnAnimeOrNothing(string $name, ?int $id): void
    {
        $titles = new AnimeTitles([
            self::anime(1, 'Hoshi no Minato', names: ['Hoshi no Minato', 'Harbor Stars']),
            self::anime(2, 'Café Lune'),
            self::anime(3, 'Garasu Suisei 2nd Season'),
            self::anime(4, 'Kumo no Fune III'),
            self::anime(5, 'Suishou no Hana: Haru no Shou'),
            self::anime(6, 'Tetsu no Niwa: Mini Anime', format: 'ona'),
            self::anime(7, 'Tetsu no Niwa: Subete no Hajimari'),
            self::anime(8, 'Yuki Machi 2nd Season'),
            self::anime(9, 'Yuki Machi: Gaiden'),
            self::anime(10, 'Furui Uta', startsOn: '2026-04-01', endsOn: '2026-06-20', finished: true),
            self::anime(11, 'Atarashii Uta', startsOn: '2027-04'),
            self::anime(12, 'Itsuka no Uta', startsOn: null),
            self::anime(13, 'Umi: Nagai Tabi'),
        ], []);

        self::assertSame($id, $titles->find($name, new DateTimeImmutable('2026-12-20T12:00:00Z'))?->id);
    }

    public function testTheOwnersChoiceComesFirst(): void
    {
        $at = new DateTimeImmutable('2026-12-20T12:00:00Z');
        $titles = new AnimeTitles(
            [self::anime(1, 'Hoshi no Minato'), self::anime(2, 'Starport')],
            [
                new ReleaseName('Starport', 1, $at, true),
                new ReleaseName('Hoshi no Minato', 2, $at),
                new ReleaseName('Gone', 99, $at, true),
            ],
        );

        self::assertSame(1, $titles->find('Starport', $at)?->id);
        self::assertSame(1, $titles->find('Hoshi no Minato', $at)?->id, 'only a choice counts, not what was found');
        self::assertNull($titles->find('Gone', $at), 'the anime chosen is not kept any more');
    }

    /** @param list<string> $names */
    private static function anime(
        int $id,
        string $title,
        array $names = [],
        string $format = 'tv',
        ?string $startsOn = '2026-10-04',
        ?string $endsOn = null,
        bool $finished = false,
    ): Anime {
        return new Anime(
            $id,
            $title,
            null,
            $names === [] ? [$title] : $names,
            $format,
            $startsOn,
            $endsOn,
            $finished,
        );
    }
}
