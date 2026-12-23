<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Teletal;

use App\Domain\TeletalDish;
use App\Domain\TeletalDishType;
use App\Domain\TeletalWeek;
use App\Infrastructure\Teletal\MenuSheet;
use App\Tests\Support\MenuFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Unit tests of reading Teletál's spreadsheet. Every dish and price is invented; only the layout is the file's. */
final class MenuSheetTest extends TestCase
{
    public function testALineWithAPriceIsADishOfThatDay(): void
    {
        $dishes = self::read([
            ['A1', 'Levesek', '', 'répaleves', 'zellerleves'],
            ['F1', "Főételek\n5 napra: 9 500 Ft", '', 'tökfasírt,  rizs', '<b>sült tök</b>, <br> rizs'],
            ['P', 'Menü', '', "almaleves,\nsült répa"],
            ['O3', 'Régi ajánlat', '', 'vendégváró'],
        ], ['A1' => [900, 950], 'F1' => [1900, 1900], 'P' => [2100, 0], 'G9' => [1000]]);

        self::assertEquals([
            new TeletalDish(1, 'A1', 'répaleves', true, 900, 'Levesek', 'Levesek', TeletalDishType::Soup),
            new TeletalDish(1, 'F1', 'tökfasírt, rizs', true, 1900, 'Főételek', 'Főételek', TeletalDishType::Main),
            new TeletalDish(1, 'P', 'almaleves / sült répa', true, 2100, 'Menük', 'Menü 1', null),
            new TeletalDish(2, 'A1', 'zellerleves', true, 950, 'Levesek', 'Levesek', TeletalDishType::Soup),
            new TeletalDish(2, 'F1', 'sült tök , rizs', true, 1900, 'Főételek', 'Főételek', TeletalDishType::Main),
        ], $dishes);
    }

    public function testAWeekendLineHasAPriceButNoName(): void
    {
        $dishes = self::read(
            [['Z10', 'Full Day menü', 'Reggeli', 'zabkása']],
            ['Z10' => [null, null, null, null, null, 4100, 4200]],
        );

        self::assertEquals([
            new TeletalDish(6, 'Z10', 'Full Day menü', false, 4100, 'Menük', 'Full Day menü', null),
            new TeletalDish(7, 'Z10', 'Full Day menü', false, 4200, 'Menük', 'Full Day menü', null),
        ], $dishes);
    }

    public function testAMenuOfSeveralMealsHasThemAll(): void
    {
        $tagged = "<ebed>zöldborsóleves,\n\ntöltött\ntök,</ebed><vacsora>padlizsánkrém</vacsora>";
        [$fullDay, $insulin] = self::read([
            ['Z10', 'Full Day menü', 'Reggeli', 'zabkása'],
            ['', '', 'Ebéd', 'lencsefőzelék'],
            ['', '', 'Vacsora', 'körtés túró'],
            ['IR', 'Inzulinrezisztens étrend', 'Ebéd', $tagged],
            ['', '', 'Vacsora', 'ismétlés'],
        ], ['Z10' => [4000], 'IR' => [3500]]);

        self::assertSame('zabkása / lencsefőzelék / körtés túró', $fullDay->name);
        self::assertSame('zöldborsóleves / töltött tök / padlizsánkrém', $insulin->name);
        self::assertSame('Inzulinrezisztens menü (85 g CH/nap)', $insulin->menuName);
    }

    #[DataProvider('categories')]
    public function testTheCategorySaysWhatALineIs(string $code, string $category, TeletalDishType $type): void
    {
        self::assertSame($type, self::read([[$code, $category, '', 'étel']], [$code => [1000]])[0]->type);
    }

    /** @return iterable<string, array{string, string, TeletalDishType}> */
    public static function categories(): iterable
    {
        yield 'soup' => ['A1', 'Levesek', TeletalDishType::Soup];
        yield 'breakfast' => ['B1', 'Pékáru és ZabKása', TeletalDishType::Breakfast];
        yield 'cold' => ['D1', 'Hidegkonyhai készítmények', TeletalDishType::Cold];
        yield 'pickle' => ['W1', 'Savanyúság', TeletalDishType::Pickle];
        yield 'bread' => ['X', 'Kenyércipó', TeletalDishType::Bread];
        yield 'dessert' => ['S1', 'Desszert és sütemény', TeletalDishType::Dessert];
        yield 'drink' => ['NF1', 'Italok', TeletalDishType::Drink];
        yield 'anything else' => ['H1', 'Tésztás ételek', TeletalDishType::Main];
        yield 'the vegan soup' => ['TVE1', '', TeletalDishType::Soup];
        yield 'a vegetarian dish' => ['TV2', '', TeletalDishType::Main];
    }

    #[DataProvider('refused')]
    public function testAFileThatIsNotAsExpectedIsRefused(string $file, string $why): void
    {
        self::assertSame($why, new MenuSheet()->dishes($file, new TeletalWeek(2027, 1)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        $line = ['A1', 'Levesek', '', 'répaleves'];
        yield 'no Excel file' => ['<!doctype html><title>Hiba</title>', 'it is no Excel file (.xls)'];
        yield 'another file' => [MenuFile::with(['Munka1' => [['x']]]), 'it has no sheet Étlap'];
        yield 'no prices' => [MenuFile::with(['Étlap' => [['x']]]), 'it has no sheet Árak'];
        yield 'another week' => [MenuFile::of(2, [$line], ['A1' => [900]]), 'it is for "2. hét", not for week 1'];
        yield 'no days' => [
            MenuFile::with(['Étlap' => [['1. hét']], 'Árak' => [['Kód']]]),
            'its first row has no days',
        ];
        yield 'nothing to order' => [MenuFile::of(1, [$line], ['A1' => [0]]), 'it has no dish with a price'];
    }

    /**
     * @param list<list<string>> $lines
     * @param array<string, list<int|null>> $prices
     * @return non-empty-list<TeletalDish>
     */
    private static function read(array $lines, array $prices): array
    {
        $dishes = new MenuSheet()->dishes(MenuFile::of(1, $lines, $prices), new TeletalWeek(2027, 1));
        self::assertIsArray($dishes);
        self::assertNotEmpty($dishes);

        return $dishes;
    }
}
