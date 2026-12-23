<?php

declare(strict_types=1);

namespace App\Domain;

/** The allergens food has to be labeled with, in the order EU law lists them. */
enum Allergen: string
{
    case Gluten = 'gluten';
    case Crustaceans = 'crustaceans';
    case Egg = 'egg';
    case Fish = 'fish';
    case Peanut = 'peanut';
    case Soy = 'soy';
    case Milk = 'milk';
    case Nuts = 'nuts';
    case Celery = 'celery';
    case Mustard = 'mustard';
    case Sesame = 'sesame';
    case Sulfites = 'sulfites';
    case Lupin = 'lupin';
    case Mollusks = 'mollusks';
}
