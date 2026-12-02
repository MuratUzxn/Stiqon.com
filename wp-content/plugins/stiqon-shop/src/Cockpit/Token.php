<?php

namespace Stiqon\Shop\Cockpit;

/**
 * The token the cockpit shows itself with when it asks for the report.
 *
 * The shop is given it as a constant in wp-config.php or, failing that, as a
 * variable of the server's environment. The cockpit sends it in the header
 * "Authorization: Bearer <token>".
 */
final class Token
{
    /**
     * A shorter one is not taken, so that guessing it stays out of reach. One
     * made with "openssl rand -hex 32" has 64 characters.
     */
    public const MINIMUM = 32;

    /**
     * The token the shop was given, or null when it has none of the minimum
     * length – then the report stays switched off.
     */
    public static function configured(string $name): ?string
    {
        $value = defined($name) ? constant($name) : getenv($name);
        $value = is_string($value) ? trim($value) : '';

        return strlen($value) >= self::MINIMUM ? $value : null;
    }

    /**
     * What an "Authorization: Bearer <token>" header carries, or null for any
     * other header.
     */
    public static function presented(string $header): ?string
    {
        return preg_match('/^Bearer +(\S+)$/i', trim($header), $match) === 1 ? $match[1] : null;
    }

    /**
     * Whether the token presented is the one configured. Both are hashed first,
     * so the comparison takes the same time whatever the length of a guess and
     * however much of it is right.
     */
    public static function matches(string $configured, ?string $presented): bool
    {
        return $presented !== null && hash_equals(hash('sha256', $configured), hash('sha256', $presented));
    }
}
