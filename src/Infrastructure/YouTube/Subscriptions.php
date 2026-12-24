<?php

declare(strict_types=1);

namespace App\Infrastructure\YouTube;

use App\Domain\FetchProblem;
use App\Domain\IncomingItems;
use App\Domain\Source;
use App\Domain\YouTube;
use DateTimeZone;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** The worker holds the source lock through each bounded batch and its outbox commit. */
final readonly class Subscriptions implements YouTube
{
    private const int DAY = 86400;
    private const int BATCH = 8;

    public function __construct(
        private HttpClientInterface $http,
        private Connections $connections,
        private ClockInterface $clock,
    ) {
    }

    public function uploads(Source $source): IncomingItems
    {
        $now = $this->clock->now();
        $time = $now->getTimestamp();
        $state = $source->state;
        if (!$source->enabled && !$source->fetchAsked) {
            return new IncomingItems([], []);
        }
        if (isset($state['refreshed']) && $state['refreshed'] < $time - 28 * self::DAY) {
            $state = [];
        }
        try {
            $token = $this->connections->credential('youtube')->accessToken;
            if ($token === null || $token === '') {
                return self::disconnected();
            }
        } catch (NoCredential) {
            return self::disconnected();
        } catch (ConnectionsUnavailable) {
            $state['next'] = $time + 300;
            return new IncomingItems([], $state, new FetchProblem('Connections unavailable', 'Retry in five minutes.'));
        }

        $day = $now->setTimezone(new DateTimeZone('America/Los_Angeles'))->format('Y-m-d');
        $used = ($state['day'] ?? null) === $day ? (int) ($state['requests'] ?? 0) : 0;
        $api = new Api($this->http, $token, $used);
        $state['day'] = $day;
        $items = [];
        $state['next'] = $time + 300;
        try {
            if (($state['backoff'] ?? 0) > $time) {
                throw new ApiFailure('backoff', (int) $state['backoff'] - $time);
            }
            [$identity, $name] = $api->identity();
            if (!$source->enabled && ($state['identity'] ?? null) !== $identity) {
                unset($state['identity'], $state['name'], $state['count'], $state['refreshed']);
            }
            if ($source->enabled && ($state['identity'] ?? null) !== $identity) {
                return self::disconnected('Confirm the selected YouTube identity with Fetch now before switching on.');
            }
            if ($source->fetchAsked || !isset($state['interval']) || ($state['refreshed'] ?? 0) <= $time - self::DAY) {
                $channels = $api->channels();
                if (!$source->enabled) {
                    return new IncomingItems([], [
                        'day' => $day, 'requests' => $api->requests(),
                        'identity' => $identity, 'name' => $name, 'count' => count($channels),
                        'refreshed' => $time, 'next' => $time + self::DAY,
                    ]);
                }
                // Replace membership only when every subscription page was valid.
                foreach (array_keys($state) as $key) {
                    $id = explode(':', $key, 2)[1] ?? null;
                    if ($id !== null && !isset($channels[$id])) {
                        unset($state[$key]);
                    }
                }
                foreach ($channels as $id => $title) {
                    $state["sub:$id"] = $title;
                }
                $state['name'] = $name;
                $state['refreshed'] = $time;
                $state['count'] = count($channels);
            }
            // Reserve room for playlist audits, subscription pages and retries.
            $interval = max($source->interval->seconds(), (int) ceil(self::DAY * (int) $state['count'] / 4000));
            $state['interval'] = $interval;
            $due = [];
            foreach (array_keys($state) as $key) {
                if (str_starts_with($key, 'sub:')) {
                    $id = substr($key, 4);
                    if ($source->fetchAsked) {
                        $state["due:$id"] = 0;
                    }
                    $due[$id] = (int) ($state["due:$id"] ?? 0);
                }
            }
            asort($due);
            $remaining = self::BATCH;
            foreach ($due as $id => $when) {
                if ($when > $time || $remaining-- <= 0) {
                    $state['next'] = min($state['next'], max($time + 60, $when));
                    break;
                }
                try {
                    if (($state["checked:$id"] ?? $time) < $time - 28 * self::DAY) {
                        // An expired checkpoint cannot justify announcing a channel's old uploads.
                        unset($state["checked:$id"], $state["head:$id"], $state["pending:$id"], $state["audit:$id"]);
                    }
                    $head = (string) ($state["head:$id"] ?? '');
                    $ids = [];
                    // While YouTube refuses its feeds, the uploads playlist tells what is new: a head missing from
                    // the feed is looked for there anyway.
                    if (($state['feedsAgain'] ?? 0) <= $time) {
                        try {
                            $ids = $api->feed($id);
                            unset($state['feedsAgain']);
                        } catch (FeedLimited $limited) {
                            $state['feedsAgain'] = $time + $limited->retry;
                        }
                    }
                    $audit = ($state["audit:$id"] ?? 0) <= $time - self::DAY;
                    $gap = $head !== '' && !in_array($head, $ids, true);
                    if ($audit || $gap || $head === '') {
                        // Back to the head, or to a margin before the last check when the head is gone.
                        $since = min($time - 7 * self::DAY, (int) ($state["checked:$id"] ?? $time) - 2 * self::DAY);
                        $playlist = $api->playlist($id, $gap ? $head : '', $now->setTimestamp($since));
                        $ids = array_merge($playlist, $ids);
                    }
                    $pending = (string) ($state["pending:$id"] ?? '');
                    [$videos, $waiting] = $api->videos(
                        array_merge($ids, $pending === '' ? [] : explode(',', $pending)),
                        $id,
                        !isset($state["checked:$id"]),
                        $now,
                    );
                    array_push($items, ...$videos);
                    $state["pending:$id"] = implode(',', $waiting);
                    // A scheduled stream is no head: once it airs it need not be where it was listed.
                    $state["head:$id"] = array_values(array_diff($ids, $waiting))[0] ?? '';
                    $state["checked:$id"] = $time;
                    $state["due:$id"] = $time + $interval;
                    $state['next'] = min($state['next'], $time + $interval);
                    if ($audit) {
                        $state["audit:$id"] = $time;
                    }
                    unset($state["failed:$id"]);
                } catch (ApiFailure $error) {
                    $state["failed:$id"] = $error->reason;
                    $state["due:$id"] = $time + $error->retry;
                    if ($error->retry >= 3600 || $error->reconnect) {
                        throw $error;
                    }
                }
            }
        } catch (ApiFailure $error) {
            if ($error->reconnect) {
                $this->connections->forget('youtube');
                return self::disconnected();
            }
            $state['backoff'] = $time + $error->retry;
            $state['next'] = min($state['backoff'], $time + 300);
            $problem = new FetchProblem(
                "YouTube check incomplete or rate limited ($error->reason).",
                'Sync will retry automatically. Check API quota if this persists.',
            );
        }
        $state['requests'] = $api->requests();
        $incomplete = 0;
        $failures = [];
        foreach (array_keys($state) as $key) {
            if (str_starts_with($key, 'sub:')) {
                $id = substr($key, 4);
                if (($state["due:$id"] ?? 0) <= $time || isset($state["failed:$id"])) {
                    $incomplete++;
                }
                if (isset($state["failed:$id"])) {
                    // Marks from before reasons were kept hold 1.
                    $reason = is_string($state["failed:$id"]) ? $state["failed:$id"] : 'unknown';
                    $failures[$reason] = ($failures[$reason] ?? 0) + 1;
                }
            }
        }
        if ($failures !== []) {
            ksort($failures);
            $counts = implode(', ', array_map(
                static fn (string $reason, int $count): string => "$count $reason",
                array_keys($failures),
                $failures,
            ));
            $problem ??= new FetchProblem("Incomplete YouTube uploads ($counts).", 'Failed channels will retry.');
        }
        $state['incomplete'] = $incomplete;
        return new IncomingItems($items, $state, $problem ?? null);
    }

    private static function disconnected(string $message = 'YouTube authorization required.'): IncomingItems
    {
        return new IncomingItems([], [], new FetchProblem(
            $message,
            'Connect YouTube, grant it to sync, then use Fetch now to verify the channel.',
            true,
        ));
    }
}
