<?php

declare(strict_types=1);

namespace App\Domain;

/** What a line of Teletál's menu is, when it is a single dish and no set menu. */
enum TeletalDishType: string
{
    case Soup = 'soup';
    case Breakfast = 'breakfast';
    case Cold = 'cold';
    case Main = 'main';
    case Pickle = 'pickle';
    case Bread = 'bread';
    case Dessert = 'dessert';
    case Drink = 'drink';
}
