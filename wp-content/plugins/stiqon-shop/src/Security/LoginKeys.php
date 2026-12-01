<?php

namespace Stiqon\Shop\Security;

use Normalizer;

/**
 * What the login brake counts by: one name, written however it is written,
 * and one connection, however many addresses it has. Pure, so it can be
 * tested without WordPress.
 */
final class LoginKeys
{
    /**
     * The form of a login name the brake counts by. The database finds one
     * account under many spellings – any letter case, full-width letters
     * ("ａｄｍｉｎ"), invisible characters (zero-width spaces, soft hyphens),
     * accents – and each spelling must not count afresh.
     */
    public static function name(string $name): string
    {
        if (class_exists(Normalizer::class)) {
            // Compatibility forms (full-width, ligatures) to plain letters, accents split off.
            $name = (string) (Normalizer::normalize($name, Normalizer::FORM_KD) ?: $name);
        }

        // Full-width ASCII also where the intl extension is missing (U+FF01–U+FF5E).
        $name = (string) preg_replace_callback('/[\x{FF01}-\x{FF5E}]/u', static fn (array $match): string => chr(mb_ord($match[0], 'UTF-8') - 0xFEE0), $name);

        // Accents and other combining marks, invisible format and control characters.
        $name = (string) preg_replace('/[\p{Mn}\p{Me}\p{Cf}\p{Cc}]/u', '', $name);
        $name = (string) preg_replace('/\s+/u', ' ', $name);

        return mb_strtolower(trim($name), 'UTF-8');
    }

    /**
     * The connection an address belongs to, or null for what is no address.
     * IPv4 counts by the address. IPv6 counts by its /64 network: a connection
     * gets a whole one, and could otherwise change addresses at every attempt.
     * An IPv4 address written as IPv6 (::ffff:192.0.2.1) is the IPv4 address.
     */
    public static function network(string $address): ?string
    {
        $packed = @inet_pton(trim($address));

        if ($packed === false) {
            return null;
        }

        if (strlen($packed) === 4) {
            return (string) inet_ntop($packed);
        }

        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
