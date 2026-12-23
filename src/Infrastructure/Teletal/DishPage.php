<?php

declare(strict_types=1);

namespace App\Infrastructure\Teletal;

use App\Domain\TeletalCourse;
use App\Domain\TeletalCourseKind;
use App\Domain\TeletalDetails;
use Dom\Element;
use Dom\HTMLDocument;
use Uri\WhatWg\Url;

use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * What Teletál's page for one dish says: its courses, each with a heading, its calories, photo, ingredients and
 * allergens. A course can come in parts, such as a pasta and its cheese, each with a net weight, an ingredient list
 * and an allergen list. When a list of allergens is missing or belongs to no course, the allergens are unknown.
 */
final readonly class DishPage
{
    private const string SITE = 'https://www.teletal.hu';
    /** a course's heading; the menu's own has the background */
    private const string HEADING = 'h1.uk-article-title:not(.uk-background-secondary)';
    private const array KINDS = [
        'leves' => TeletalCourseKind::Soup,
        'foetel' => TeletalCourseKind::Main,
        'desszert' => TeletalCourseKind::Dessert,
        'sutemeny' => TeletalCourseKind::Dessert,
        'joghurt' => TeletalCourseKind::Dessert,
        'savanyusag' => TeletalCourseKind::Side,
        'koret' => TeletalCourseKind::Side,
    ];

    public function __construct(private AllergenWords $words)
    {
    }

    /** The details, without courses when they can't be told apart; null when it is no page of a dish at all. */
    public function details(string $html): ?TeletalDetails
    {
        $page = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $headings = iterator_to_array($page->querySelectorAll(self::HEADING), false);
        if ($headings === []) {
            return null;
        }
        $servings = [];
        foreach ($page->querySelectorAll('.en_adag') as $element) {
            $serving = self::textOf($element);
            if (stripos($serving, 'kcal') !== false) {
                $servings[] = self::kcal($serving);
            }
        }
        $scopes = array_map(self::scope(...), $headings);
        // when an allergen list on the page belongs to no course, no course's allergens are trusted
        $inCourses = array_merge(...$scopes);
        $trusted = count(self::labels([$page->documentElement], 'allergenek'))
            === count(self::labels($inCourses, 'allergenek'));
        $courses = [];
        foreach ($headings as $index => $heading) {
            $kcal = $servings[$index] ?? null;
            if ($kcal !== null) {
                $courses[] = $this->course($heading, $kcal, $scopes[$index] ?? [], $trusted);
            }
        }

        return new TeletalDetails(
            count($servings) === count($headings) && count($courses) === count($headings) ? $courses : [],
        );
    }

    /** @param list<Element> $scope */
    private function course(Element $heading, float $kcal, array $scope, bool $trusted): TeletalCourse
    {
        $ingredients = array_values(array_filter(self::values($scope, 'osszetevok')));
        $lists = self::values($scope, 'allergenek');
        $known = array_values(array_filter($lists));
        $parts = max(count(self::labels($scope, 'nettosuly')), count($ingredients), count($lists));
        // every part needs an allergen list of its own
        $complete = $trusted && count($known) === $parts;
        $bold = [];
        foreach ($ingredients as $list) {
            foreach ($list->querySelectorAll('strong, b') as $element) {
                $bold[] = self::textOf($element);
            }
        }
        $filled = static fn (string $text): bool => $text !== '';
        $texts = array_filter(array_map(self::textOf(...), $ingredients), $filled);

        return new TeletalCourse(
            self::textOf($heading),
            $kcal,
            self::kind($heading),
            self::photo($scope),
            $this->words->allergens(
                $complete ? array_map(self::textOf(...), $known) : [],
                array_values(array_filter($bold, $filled)),
            ),
            $texts === [] ? null : implode('; ', $texts),
        );
    }

    /**
     * What belongs to a course: what follows its heading, up to the next heading.
     *
     * @return list<Element>
     */
    private static function scope(Element $heading): array
    {
        $scope = [];
        $next = $heading->nextElementSibling;
        while ($next !== null && !in_array($next->localName, ['h1', 'h2'], true)) {
            $scope[] = $next;
            $next = $next->nextElementSibling;
        }

        return $scope;
    }

    /** From the heading above the course, such as "1.hét Hétfő: Q (1) leves". */
    private static function kind(Element $heading): ?TeletalCourseKind
    {
        $above = $heading->previousElementSibling;
        while ($above !== null && $above->localName !== 'h2') {
            $above = $above->previousElementSibling;
        }
        $text = $above === null ? '' : PlainText::plain(self::textOf($above));

        return preg_match('/\(\d+\)\s+(.+)$/', $text, $kind) === 1 ? self::KINDS[$kind[1] ?? ''] ?? null : null;
    }

    /**
     * The first photo of the dish itself, 640 pixels wide where there is one. Other pictures and other sites' are none.
     *
     * @param list<Element> $scope
     */
    private static function photo(array $scope): ?string
    {
        foreach ($scope as $element) {
            $images = $element->localName === 'img' ? [$element] : $element->querySelectorAll('img');
            foreach ($images as $image) {
                $url = self::photoUrl($image);
                if ($url !== null) {
                    return $url;
                }
            }
        }

        return null;
    }

    private static function photoUrl(Element $image): ?string
    {
        $sources = [];
        foreach (explode(',', $image->getAttribute('srcset') ?? '') as $entry) {
            // "/etel_kepek/soup.jpg 640w"
            $parts = explode(' ', PlainText::oneLine($entry));
            if ($parts[0] !== '') {
                $sources[$parts[1] ?? ''] ??= $parts[0];
            }
        }
        $source = $sources['640w'] ?? array_first($sources) ?? $image->getAttribute('src') ?? '';
        $url = $source === '' ? null : Url::parse($source, Url::parse(self::SITE));

        return $url !== null && str_starts_with($url->toAsciiString(), self::SITE . '/etel_kepek/')
            ? $url->toAsciiString()
            : null;
    }

    /** "1,250 kcal" is 1250; null when it is no number. */
    private static function kcal(string $serving): ?float
    {
        $number = str_replace(',', '', trim(preg_replace('/kcal\s*$/i', '', $serving)));

        return is_numeric($number) && (float) $number >= 0 ? (float) $number : null;
    }

    /**
     * The bold labels with this text, as `PlainText::letters()`, such as "allergenek" for "Allergének:".
     *
     * @param list<?Element> $scope
     * @return list<Element>
     */
    private static function labels(array $scope, string $label): array
    {
        $labels = [];
        foreach ($scope as $element) {
            foreach ($element?->querySelectorAll('strong') ?? [] as $strong) {
                if (PlainText::letters(self::textOf($strong)) === $label) {
                    $labels[] = $strong;
                }
            }
        }

        return $labels;
    }

    /**
     * What stands after each label, as in `<span><strong>Allergének:</strong></span><span>Glutén, Tej</span>`; null for
     * one whose value is not there.
     *
     * @param list<Element> $scope
     * @return list<?Element>
     */
    private static function values(array $scope, string $label): array
    {
        return array_map(static function (Element $title): ?Element {
            $value = $title->parentElement?->nextElementSibling;

            return $value?->localName === 'span' ? $value : null;
        }, self::labels($scope, $label));
    }

    private static function textOf(Element $element): string
    {
        return PlainText::oneLine($element->textContent ?? '');
    }
}
