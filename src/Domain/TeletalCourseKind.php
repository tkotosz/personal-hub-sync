<?php

declare(strict_types=1);

namespace App\Domain;

/** What a course of a dish is, as Teletál's page for the dish says. */
enum TeletalCourseKind: string
{
    case Soup = 'soup';
    case Main = 'main';
    case Side = 'side';
    case Dessert = 'dessert';
}
