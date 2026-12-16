<?php

declare(strict_types=1);

namespace App\Presentation\Events;

/**
 * The events the service listens to: its queue on the `events` exchange (named after the service;
 * the platform lets its broker user use only `sync` and `sync.*`) and the routing key
 * patterns bound to it. `db:migrate` declares them; the worker consumes them.
 */
final readonly class Subscriptions
{
    public const string QUEUE = 'sync';

    /** @var list<string> */
    public const array PATTERNS = ['sync.note.created'];
}
