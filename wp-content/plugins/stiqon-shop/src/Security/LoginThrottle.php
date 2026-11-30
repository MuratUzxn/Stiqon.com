<?php

namespace Stiqon\Shop\Security;

use WP_Error;

/**
 * The login brake. After Attempts::PER_NAME failed logins with one name from
 * one address within a quarter of an hour, that name is refused from that
 * address for a quarter of an hour – with the right password too. After
 * Attempts::PER_ADDRESS failed logins from one address, whatever the names,
 * every name is. It covers each login that goes through WordPress: its own
 * login page and the shop's account page alike.
 *
 * A name that has no account is braked like one that has, so the brake does not
 * tell either. Nothing is kept that shows an address or a name: the states are
 * transients named by a hash made with the site's secret salt, and they expire
 * with the lock.
 *
 * Behind a proxy or CDN that shows every visitor under one address of its own,
 * the brake would lock everybody at once: such a shop says where the visitor's
 * address is, with the filter "stiqon_login_client_address" (see the README).
 */
final class LoginThrottle
{
    /** Error code of a login refused by the brake. */
    public const LOCKED = 'stiqon_login_locked';

    private const PREFIX = 'stiqon_login_';

    /** The name given at the login being checked: the one a successful login forgives. */
    private static ?string $given = null;

    public static function register(): void
    {
        // After everything else has had its say – WordPress' password check (20),
        // Two Factor (31), the neutral message (100): while locked, even a right
        // password gets this answer.
        add_filter('authenticate', [self::class, 'refuse'], 999, 2);
        add_action('wp_login_failed', [self::class, 'count'], 10, 2);
        add_action('wp_login', [self::class, 'forgive'], 10, 1);
    }

    /**
     * The address of the visitor who is logging in, or null where there is none
     * (the command line), and failed logins are not counted.
     */
    public static function address(): ?string
    {
        $address = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';

        /**
         * The visitor's address, for a shop behind a proxy that shows every
         * visitor under its own. Take it only from a header that proxy sets and
         * nobody else can: a visitor can send any header they like.
         *
         * @param string $address What the server reports (REMOTE_ADDR).
         */
        $address = apply_filters('stiqon_login_client_address', $address);

        return is_string($address) && filter_var($address, FILTER_VALIDATE_IP) !== false ? $address : null;
    }

    /**
     * Turns a login away while its name or its address is locked.
     */
    public static function refuse(mixed $user, mixed $username = ''): mixed
    {
        $name = is_string($username) ? trim($username) : '';
        $address = self::address();

        if ($name === '' || $address === null) {
            return $user;
        }

        self::$given = $name;

        $now = time();
        $wait = max(
            Attempts::lockedFor(get_transient(self::key($address)), $now),
            Attempts::lockedFor(get_transient(self::key($address, $name)), $now),
        );

        if ($wait === 0) {
            return $user;
        }

        $minutes = (int) ceil($wait / 60);

        return new WP_Error(self::LOCKED, sprintf(
            'Zu viele fehlgeschlagene Anmeldungen. Bitte versuchen Sie es in %s noch einmal. <a href="%s">Passwort vergessen?</a>',
            $minutes === 1 ? 'einer Minute' : $minutes.' Minuten',
            esc_url(wp_lostpassword_url()),
        ));
    }

    /**
     * Counts a failed login, for its name at its address and for the address.
     * A login the brake turned away is not counted again.
     */
    public static function count(mixed $username = '', mixed $error = null): void
    {
        $name = is_string($username) ? trim($username) : '';
        $address = self::address();

        if ($name === '' || $address === null || ($error instanceof WP_Error && $error->get_error_code() === self::LOCKED)) {
            return;
        }

        $now = time();

        self::store(self::key($address), Attempts::failed(get_transient(self::key($address)), $now, Attempts::PER_ADDRESS), $now);
        self::store(self::key($address, $name), Attempts::failed(get_transient(self::key($address, $name)), $now, Attempts::PER_NAME), $now);
    }

    /**
     * A login that succeeded forgets the failures of its name at its address –
     * as typed (an e-mail address, say) and as the account's login name.
     */
    public static function forgive(mixed $login = ''): void
    {
        $address = self::address();

        if ($address === null) {
            return;
        }

        foreach (array_unique(array_filter([self::$given, is_string($login) ? $login : null])) as $name) {
            self::forget($address, $name);
        }
    }

    /**
     * Lifts the brake for a name at an address, or – without a name – for the
     * address as a whole (its count over all names).
     */
    public static function forget(string $address, ?string $name = null): void
    {
        delete_transient(self::key($address, $name));
    }

    /**
     * Name of the transient for an address, or for a name at an address. Names
     * are compared without regard to case, as WordPress finds accounts.
     */
    private static function key(string $address, ?string $name = null): string
    {
        $subject = $name === null ? 'address '.$address : 'name '.$address."\n".strtolower(trim($name));

        return self::PREFIX.wp_hash($subject);
    }

    private static function store(string $key, array $state, int $now): void
    {
        $keep = Attempts::keepFor($state, $now);

        if ($keep === 0) {
            delete_transient($key);

            return;
        }

        set_transient($key, $state, $keep);
    }
}
