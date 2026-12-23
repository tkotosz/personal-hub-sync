<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Teletal;

use App\Domain\Allergen;
use App\Domain\TeletalCourse;
use App\Domain\TeletalCourseKind;
use App\Domain\TeletalDetails;
use App\Infrastructure\Teletal\AllergenWords;
use App\Infrastructure\Teletal\DishPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Unit tests of reading Teletál's page for a dish. The dishes are invented; only the layout is the page's. */
final class DishPageTest extends TestCase
{
    public function testEachCourseHasItsOwnDetails(): void
    {
        $details = self::read(
            self::course(1, 'leves', 'Zöldségleves', '1,240.5 kcal', [
                ['víz, <strong>zeller</strong>, tészta (<strong>búzaliszt</strong>)', 'Zeller, Glutén'],
            ], '<img src="/icons/badge.png"><img srcset="/etel_kepek/small.jpg 200w, /etel_kepek/soup.jpg 640w">'),
            self::course(2, 'foetel', 'Párolt rizs', '300 kcal', [['rizs, víz', '-']]),
        );

        self::assertSame(1540.5, $details->kcal());
        self::assertEquals([
            new TeletalCourse(
                'Zöldségleves',
                1240.5,
                TeletalCourseKind::Soup,
                'https://www.teletal.hu/etel_kepek/soup.jpg',
                [Allergen::Gluten, Allergen::Celery],
                'víz, zeller, tészta (búzaliszt)',
            ),
            new TeletalCourse('Párolt rizs', 300, TeletalCourseKind::Main, null, [], 'rizs, víz'),
        ], $details->courses);
    }

    /**
     * @param list<array{?string, ?string}> $parts
     * @param list<Allergen>|null $expected
     */
    #[DataProvider('allergens')]
    public function testAnythingUnclearLeavesTheAllergensUnknown(array $parts, ?array $expected): void
    {
        $details = self::read(self::course(1, 'foetel', 'Étel', '100 kcal', $parts));

        self::assertSame($expected, $details->courses[0]->allergens);
    }

    /** @return iterable<string, array{list<array{?string, ?string}>, list<Allergen>|null}> */
    public static function allergens(): iterable
    {
        yield 'a bold ingredient missing from the list' => [
            [['<strong>tehéntej</strong>', 'Glutén']],
            [Allergen::Gluten, Allergen::Milk],
        ];
        yield 'a word broken by a hyphen' => [[['<strong>kén- dioxid</strong>', '-']], [Allergen::Sulfites]];
        yield 'one of several words' => [[['<strong>teljes kiőrlésű búzaliszt</strong>', '-']], [Allergen::Gluten]];
        yield 'no ingredients' => [[[null, 'Glutén']], [Allergen::Gluten]];
        yield 'two parts' => [
            [['spagetti (<strong>búzaliszt</strong>)', 'Glutén'], ['(<strong>tej</strong>)', 'Tej']],
            [Allergen::Gluten, Allergen::Milk],
        ];
        yield 'a name nobody knows' => [[['saláta', 'Tej, Csodabogyó']], null];
        yield 'a bold ingredient nobody knows' => [[['<strong>rejtélyes adalék</strong>', 'Mustár']], null];
        yield 'an empty list' => [[['saláta', ' ']], null];
        yield 'no list' => [[['saláta', null]], null];
        yield 'a part without a list' => [[['csirke', '-'], ['szósz', null]], null];
    }

    public function testAListThatBelongsToNoCourseLeavesAllUnknown(): void
    {
        $details = self::read(
            '<div><span><strong>Allergének:</strong></span><span>Glutén</span></div>',
            self::course(1, 'leves', 'Leves', '200 kcal', [['víz', '-']]),
        );

        self::assertSame(200.0, $details->kcal());
        self::assertNull($details->courses[0]->allergens);
    }

    public function testAPhotoOfAnotherSiteIsNone(): void
    {
        $details = self::read(
            self::course(1, 'leves', 'Leves', '1 kcal', [], '<img src="https://images.example/etel_kepek/a.jpg">'),
        );

        self::assertNull($details->courses[0]->photo);
    }

    public function testCoursesWithoutTheirCaloriesCantBeToldApart(): void
    {
        $details = self::read(
            self::course(1, 'leves', 'Leves', '200 kcal', []),
            self::course(2, 'foetel', 'Főétel', 'nincs adat', []),
        );

        self::assertSame([], $details->courses);
        self::assertNull($details->kcal());
    }

    public function testAnotherPageIsNoDish(): void
    {
        self::assertNull(new DishPage(new AllergenWords())->details('<h1>Hiba</h1>'));
        self::assertNull(new DishPage(new AllergenWords())->details(''));
    }

    private static function read(string ...$courses): TeletalDetails
    {
        $details = new DishPage(new AllergenWords())->details(
            '<h1 class="uk-article-title uk-background-secondary">Q menü</h1>' . implode('', $courses),
        );
        self::assertNotNull($details);

        return $details;
    }

    /**
     * A course in the page's layout, with a net weight, an ingredient and an allergen list for each part; null leaves
     * a list out.
     *
     * @param list<array{?string, ?string}> $parts
     */
    private static function course(
        int $number,
        string $kind,
        string $name,
        string $kcal,
        array $parts,
        string $images = '',
    ): string {
        $rows = '';
        foreach ($parts as [$ingredients, $allergens]) {
            $lists = ['Nettó súly:' => '100 g', 'Összetevők:' => $ingredients, 'Allergének:' => $allergens];
            foreach ($lists as $label => $text) {
                $rows .= $text === null ? '' : "<div><span uk-icon=\"tag\"></span><span><strong>$label</strong></span>"
                    . "<span>$text</span></div>";
            }
        }

        return "<section><h2>1.hét Hétfő: Q ($number) $kind</h2><h1 class=\"uk-article-title\">$name</h1><div>$images"
            . "<span class=\"en_adag\">1 adagban</span><span class=\"en_adag\">$kcal</span>$rows</div></section>";
    }
}
