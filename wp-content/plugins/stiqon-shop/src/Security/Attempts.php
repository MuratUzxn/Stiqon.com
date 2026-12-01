<?php

namespace Stiqon\Shop\Security;

/**
 * What the login brake remembers about one address, or about one name at one
 * address: when the failed logins of the last quarter of an hour were, and
 * until when logins are refused. Only the arithmetic lives here, so that it
 * can be tested without WordPress; LoginThrottle keeps the states.
 *
 * A state is an array with the keys "failures" (times of failed logins, as
 * Unix timestamps) and "until" (end of the lock; 0 for none). Anything else –
 * a transient that is gone, something another plugin wrote – counts as a
 * state without failures.
 */
final class Attempts
{
    /** How long failed logins are remembered, and how long a lock lasts, in seconds. */
    public const WINDOW = 15 * 60;

    /** Failed logins with one name from one address before that name is refused there. */
    public const PER_NAME = 5;

    /** Failed logins from one address, whatever the names, before the address is refused. */
    public const PER_ADDRESS = 30;

    /**
     * @return array{failures: list<int>, until: int}
     */
    public static function normalised(mixed $state): array
    {
        $state = is_array($state) ? $state : [];
        $failures = is_array($state['failures'] ?? null) ? array_values(array_filter($state['failures'], 'is_int')) : [];
        $until = is_int($state['until'] ?? null) ? $state['until'] : 0;

        return ['failures' => $failures, 'until' => $until];
    }

    /** How many seconds the lock of a state still lasts at $now; 0 when there is none. */
    public static function lockedFor(mixed $state, int $now): int
    {
        return max(0, self::normalised($state)['until'] - $now);
    }

    /**
     * The state after one more failed login at $now. The failure that reaches
     * $limit within the window starts a lock of one window. While a lock lasts,
     * nothing changes: it ends when it said it would, however often somebody
     * keeps trying.
     *
     * @return array{failures: list<int>, until: int}
     */
    public static function failed(mixed $state, int $now, int $limit): array
    {
        $state = self::normalised($state);

        if ($state['until'] > $now) {
            return $state;
        }

        $failures = array_values(array_filter(
            $state['failures'],
            static fn (int $time): bool => $time > $now - self::WINDOW && $time <= $now,
        ));
        $failures[] = $now;

        if (count($failures) >= $limit) {
            return ['failures' => [], 'until' => $now + self::WINDOW];
        }

        return ['failures' => $failures, 'until' => 0];
    }

    /**
     * For how many seconds from $now a state still matters – until its lock has
     * ended and its last failure has left the window; 0 when it can go.
     */
    public static function keepFor(mixed $state, int $now): int
    {
        $state = self::normalised($state);
        $ends = array_map(static fn (int $time): int => $time + self::WINDOW, $state['failures']);
        $ends[] = $state['until'];

        return max(0, max($ends) - $now);
    }

    /*
     * What the brake keeps per connection: the connection's own failures and
     * lock, and under "names" the same for each name tried from it (by a key the
     * brake makes from the name). One record per connection, so that trying many
     * names adds no records – and they are counted under one lock.
     */

    /**
     * @return array{failures: list<int>, until: int, names: array<string, array{failures: list<int>, until: int}>}
     */
    public static function connection(mixed $state): array
    {
        $names = [];

        foreach (is_array($state) && is_array($state['names'] ?? null) ? $state['names'] : [] as $key => $entry) {
            if (is_string($key) && $key !== '') {
                $names[$key] = self::normalised($entry);
            }
        }

        return self::normalised($state) + ['names' => $names];
    }

    /** How many seconds logins with a name from a connection are still refused at $now. */
    public static function waitFor(mixed $state, string $name, int $now): int
    {
        $state = self::connection($state);

        return max(self::lockedFor($state, $now), self::lockedFor($state['names'][$name] ?? null, $now));
    }

    /**
     * The connection's state after a failed login with a name at $now: counted
     * for the connection (Attempts::PER_ADDRESS) and for the name
     * (Attempts::PER_NAME). Names whose failures have all left the window are
     * forgotten on the way.
     *
     * @return array{failures: list<int>, until: int, names: array<string, array{failures: list<int>, until: int}>}
     */
    public static function failedWith(mixed $state, string $name, int $now): array
    {
        $state = self::connection($state);
        $names = $state['names'];
        $names[$name] = self::failed($names[$name] ?? null, $now, self::PER_NAME);

        return self::failed($state, $now, self::PER_ADDRESS) + [
            'names' => array_filter($names, static fn (array $entry): bool => self::keepFor($entry, $now) > 0),
        ];
    }

    /**
     * The connection's state after a login with a name succeeded: the name's
     * failures are forgiven. The connection's own count stays – many names tried
     * and one that worked is still many names tried.
     *
     * @return array{failures: list<int>, until: int, names: array<string, array{failures: list<int>, until: int}>}
     */
    public static function succeededWith(mixed $state, string $name): array
    {
        $state = self::connection($state);
        unset($state['names'][$name]);

        return $state;
    }

    /** For how many seconds from $now a connection's state still matters; 0 when it can go. */
    public static function keepConnectionFor(mixed $state, int $now): int
    {
        $state = self::connection($state);
        $keep = [self::keepFor($state, $now)];

        foreach ($state['names'] as $entry) {
            $keep[] = self::keepFor($entry, $now);
        }

        return max($keep);
    }
}
