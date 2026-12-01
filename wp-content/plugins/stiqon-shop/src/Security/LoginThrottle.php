<?php

namespace Stiqon\Shop\Security;

use WP_Error;

/**
 * The login brake. After Attempts::PER_NAME failed logins with one name from
 * one connection within a quarter of an hour, that name is refused from that
 * connection for a quarter of an hour – with the right password too. After
 * Attempts::PER_ADDRESS failed logins from one connection, whatever the names,
 * every name is. It covers each login that goes through WordPress: its own
 * login page and the shop's account page alike, and the codes of the second
 * factor (Two Factor reports a wrong one like a failed login).
 *
 * - One name is one name however it is written (LoginKeys::name()), and one
 *   connection is one connection however many addresses it has: IPv6 counts by
 *   its /64 network (LoginKeys::network()).
 * - Logins from one connection are checked one after the other, under a lock of
 *   the database: requests sent all at once cannot slip past the count before
 *   it is written.
 * - A refused login is refused before WordPress checks its password: it costs
 *   the server nothing, and how long it takes does not tell whether the
 *   account exists.
 * - A name without an account is braked like one with. Nothing is kept that
 *   shows an address or a name: one transient per connection, named by a hash
 *   made with the site's secret salt, with the names inside as such hashes too,
 *   gone with the last failure or lock.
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

    /** WordPress' checks of a password, left out for a login that is refused anyway. */
    private const PASSWORD_CHECKS = ['wp_authenticate_username_password', 'wp_authenticate_email_password', 'wp_authenticate_application_password'];

    /** How long a login waits for the one before it from the same connection, in seconds. */
    private const QUEUE = 5;

    /** The name given at the login being checked (as LoginKeys::name() writes it). */
    private static ?string $given = null;

    /** The connection whose lock this request holds. */
    private static ?string $held = null;

    /** Password checks taken out for a refused login, with their priority; and the refusal. */
    private static array $skipped = [];

    private static ?WP_Error $refusal = null;

    public static function register(): void
    {
        // First and last of everything that checks a login: WordPress' password check (20),
        // Two Factor (31), the neutral message (100) run in between.
        add_filter('authenticate', [self::class, 'refuse'], 0, 2);
        add_filter('authenticate', [self::class, 'answer'], PHP_INT_MAX);
        add_action('wp_login_failed', [self::class, 'count'], 10, 2);
        add_action('wp_login', [self::class, 'forgive'], 10, 1);
        add_action('shutdown', [self::class, 'release']);
    }

    /**
     * The connection the visitor who is logging in belongs to, or null where
     * there is none (the command line), and nothing is counted.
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

        return is_string($address) ? LoginKeys::network($address) : null;
    }

    /**
     * Turns a login away while its name or its connection is locked – before
     * anything checks the password.
     */
    public static function refuse(mixed $user, mixed $username = ''): mixed
    {
        $name = is_string($username) ? LoginKeys::name($username) : '';
        $connection = self::address();

        if ($name === '' || $connection === null) {
            return $user;
        }

        self::$given = $name;

        if (! self::hold($connection)) {
            // Another login from this connection did not finish within the wait.
            return self::refused(60);
        }

        $wait = Attempts::waitFor(get_transient(self::key($connection)), self::nameKey($name), time());

        if ($wait === 0) {
            return $user;
        }

        // Nothing is counted for a refused login.
        self::release();

        return self::refused($wait);
    }

    /**
     * The last word on a login: puts back the password checks a refusal took
     * out, and keeps the refusal, whatever ran in between.
     */
    public static function answer(mixed $user): mixed
    {
        if (self::$refusal === null) {
            return $user;
        }

        foreach (self::$skipped as $check => $priority) {
            add_filter('authenticate', $check, $priority, 3);
        }

        $refusal = self::$refusal;
        self::$skipped = [];
        self::$refusal = null;

        return $refusal;
    }

    /**
     * Counts a failed login – for its name and for its connection. A login the
     * brake turned away is not counted again.
     */
    public static function count(mixed $username = '', mixed $error = null): void
    {
        $name = is_string($username) ? LoginKeys::name($username) : '';
        $connection = self::address();

        if ($name === '' || $connection === null || ($error instanceof WP_Error && $error->get_error_code() === self::LOCKED)) {
            self::release();

            return;
        }

        if (self::hold($connection)) {
            $now = time();
            $key = self::key($connection);

            self::store($key, Attempts::failedWith(get_transient($key), self::nameKey($name), $now), $now);
        }

        self::release();
    }

    /**
     * A login that succeeded forgives the failures of its name at its connection
     * – as typed (an e-mail address, say) and as the account's login name.
     */
    public static function forgive(mixed $login = ''): void
    {
        $connection = self::address();

        if ($connection !== null && self::hold($connection)) {
            $key = self::key($connection);
            $state = get_transient($key);

            foreach (array_unique(array_filter([self::$given, is_string($login) ? LoginKeys::name($login) : ''])) as $name) {
                $state = Attempts::succeededWith($state, self::nameKey($name));
            }

            self::store($key, $state, time());
        }

        self::release();
    }

    /**
     * Lifts the brake for a name at a connection, or – without a name – for the
     * connection as a whole. The connection as address() gives it.
     */
    public static function forget(string $connection, ?string $name = null): void
    {
        $key = self::key($connection);

        if ($name === null) {
            delete_transient($key);

            return;
        }

        self::store($key, Attempts::succeededWith(get_transient($key), self::nameKey(LoginKeys::name($name))), time());
    }

    /** Gives up the lock this request holds, if any. */
    public static function release(): void
    {
        global $wpdb;

        if (self::$held === null) {
            return;
        }

        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::key(self::$held)));
        self::$held = null;
    }

    /**
     * Takes the database's lock for a connection, waiting for a login from the
     * same connection to finish. False when the wait ran out. Where the database
     * cannot lock at all, logins go ahead as before, one count possibly lost.
     */
    private static function hold(string $connection): bool
    {
        global $wpdb;

        if (self::$held === $connection) {
            return true;
        }

        self::release();

        $got = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', self::key($connection), self::QUEUE));

        if ((string) $got === '1') {
            self::$held = $connection;
        }

        return (string) $got !== '0';
    }

    /**
     * The refusal of a login, with the time left. WordPress' password checks are
     * taken out until answer() has run.
     */
    private static function refused(int $wait): WP_Error
    {
        foreach (self::PASSWORD_CHECKS as $check) {
            $priority = has_filter('authenticate', $check);

            if ($priority !== false) {
                remove_filter('authenticate', $check, $priority);
                self::$skipped[$check] = $priority;
            }
        }

        $minutes = max(1, (int) ceil($wait / 60));

        return self::$refusal = new WP_Error(self::LOCKED, sprintf(
            'Zu viele fehlgeschlagene Anmeldungen. Bitte versuchen Sie es in %s noch einmal. <a href="%s">Passwort vergessen?</a>',
            $minutes === 1 ? 'einer Minute' : $minutes.' Minuten',
            esc_url(wp_lostpassword_url()),
        ));
    }

    /** Name of the transient (and of the database's lock) for a connection. */
    private static function key(string $connection): string
    {
        return self::PREFIX.wp_hash('connection '.$connection);
    }

    /** How a name appears in a connection's state: a hash, never the name. */
    private static function nameKey(string $name): string
    {
        return substr(wp_hash('name '.$name), 0, 20);
    }

    private static function store(string $key, array $state, int $now): void
    {
        $keep = Attempts::keepConnectionFor($state, $now);

        if ($keep === 0) {
            delete_transient($key);

            return;
        }

        set_transient($key, $state, $keep);
    }
}
