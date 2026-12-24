<?php

declare(strict_types=1);

namespace App\Application\ChooseStory\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** There is no story with this id. */
final readonly class StoryNotFound implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
