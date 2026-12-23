<?php

declare(strict_types=1);

namespace App\Infrastructure\Teletal;

use App\Domain\Allergen;

use function Safe\preg_replace;
use function Safe\preg_split;

/**
 * A course's allergens, from how Teletál writes them. Each part of a course has an allergen list with short names
 * ("Glutén, Tej, Zeller", or "-" for none), and its ingredient list has the ingredients that carry one in bold
 * ("búzaliszt", "tejföl"). Anything that matches no allergen makes them unknown (null): a course that is unclear is
 * never taken for one without an allergen.
 */
final readonly class AllergenWords
{
    /** how the words for each allergen start, in the lists and in the bold ingredients, as `PlainText::letters()` */
    private const array STARTS = [
        'gluten' => [
            'gluten', 'buza', 'rozs', 'arpa', 'zab', 'tonkoly', 'durum', 'kamut', 'graham', 'bulgur', 'kuszkusz',
            'szejtan', 'seitan', 'liszt', 'zsemle', 'kenyer', 'toast', 'morzsa',
        ],
        'crustaceans' => ['rak', 'garnela', 'homar', 'langusztin', 'scampi'],
        'egg' => ['tojas', 'tyuktojas', 'furjtojas'],
        'fish' => [
            'hal', 'tonhal', 'tokehal', 'lazac', 'hekk', 'pisztrang', 'makrela', 'szardella', 'szardinia',
            'pangasius', 'harcsa', 'ponty', 'sullo', 'tilapia',
        ],
        'peanut' => ['foldimogyoro'],
        'soy' => ['szoja', 'tofu'],
        'milk' => [
            'tej', 'tehentej', 'kecsketej', 'juhtej', 'bivalytej', 'iro', 'laktoz', 'vaj', 'sajt', 'marvanysajt',
            'kecskesajt', 'juhsajt', 'turo', 'joghurt', 'kefir', 'savo', 'kazein', 'parmezan', 'mozzarella',
            'mascarpone', 'ricotta', 'rikotta', 'feta', 'gouda', 'edami', 'trappista', 'cheddar', 'camembert', 'brie',
            'ementali', 'emmentali',
        ],
        'nuts' => [
            'dio', 'hejas', 'mandula', 'mogyoro', 'torokmogyoro', 'kesu', 'pekan', 'pisztacia', 'makadam', 'brazil',
        ],
        'celery' => ['zeller'],
        'mustard' => ['mustar'],
        'sesame' => ['szezam'],
        'sulfites' => [
            'kendioxid', 'szulfit', 'natriumszulfit', 'natriumhidrogenszulfit', 'natriumbiszulfit',
            'natriummetabiszulfit', 'natriumdiszulfit', 'kaliummetabiszulfit', 'kaliumdiszulfit', 'kaliumszulfit',
            'kaliumhidrogenszulfit', 'kaliumbiszulfit', 'kalciumszulfit', 'kalciumhidrogenszulfit', 'feherbor',
            'vorosbor', 'rozebor',
        ],
        'lupin' => ['csillagfurt'],
        'mollusks' => ['puhatestu', 'kagylo', 'osztriga', 'tintahal', 'polip', 'kalmar', 'csiga'],
    ];

    /**
     * @param list<string> $lists the allergen lists of the course's parts
     * @param list<string> $boldIngredients
     * @return list<Allergen>|null in the order EU law lists them; empty only when the lists say "-" and no ingredient
     *     is in bold
     */
    public function allergens(array $lists, array $boldIngredients): ?array
    {
        if ($lists === []) {
            return null;
        }
        $found = [];
        foreach ($boldIngredients as $text) {
            // a bold part may hold several words ("teljes kiőrlésű búzaliszt"); a hyphen joins one ("kén-dioxid")
            $of = [];
            foreach (self::split('/[\s,;:()\/]+/u', preg_replace('/\s*-\s*/u', '-', $text)) as $word) {
                array_push($of, ...self::of($word));
            }
            if ($of === []) {
                return null;
            }
            array_push($found, ...$of);
        }
        foreach ($lists as $list) {
            if (trim($list) === '-') {
                continue;
            }
            $names = array_filter(self::split('/[,;]/', $list), static fn (string $name): bool => trim($name) !== '');
            if ($names === []) {
                return null;
            }
            foreach ($names as $name) {
                $of = self::of($name);
                if ($of === []) {
                    return null;
                }
                array_push($found, ...$of);
            }
        }

        return array_values(array_filter(
            Allergen::cases(),
            static fn (Allergen $allergen): bool => in_array($allergen, $found, true),
        ));
    }

    /** @return list<Allergen> the allergens whose words a text starts with */
    private static function of(string $text): array
    {
        $word = PlainText::letters($text);

        return $word === '' ? [] : array_values(array_filter(
            Allergen::cases(),
            static fn (Allergen $allergen): bool => array_any(
                self::STARTS[$allergen->value],
                static fn (string $start): bool => str_starts_with($word, $start),
            ),
        ));
    }

    /** @return list<string> */
    private static function split(string $separator, string $text): array
    {
        return array_values(array_filter(preg_split($separator, $text), is_string(...)));
    }
}
