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
 * - One name is one name however it is written: the brake counts a name by
 *   what the database sees in it – its weight under the collation of the users
 *   table, the very comparison by which WordPress finds the account. Letter
 *   case, accents, other digits, combining letters and whatever the database
 *   ignores make no new name, with or without an account behind it. (Where the
 *   database cannot say, LoginKeys::name() stands in.) An account's login name
 *   and its e-mail address remain two names – counting them as one would tell
 *   whoever tries which address belongs to which account.
 * - One connection is one connection however many addresses it has: IPv6
 *   counts by its /64 network (LoginKeys::network()).
 * - With a second factor, a login is finished only when its code is right: a
 *   locked name gets no code checked – at the login, and where Two Factor asks
 *   a logged-in account for its code again –, and the failures of a name, and
 *   of the account's e-mail address, are forgiven after the code, not after the
 *   password. Two Factor's answer that codes come too fast checks no code and
 *   counts as no failure.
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

    /**
     * The longest name a login is checked with, in characters. No login name (60)
     * and no e-mail address (100) is longer: a longer name is a spelling made long
     * – and one of megabytes the database will not even weigh, while WordPress
     * still finds the account under it.
     */
    private const LONGEST = 200;

    /** The name given at the login being checked, as typed. */
    private static ?string $given = null;

    /** The column of the users table whose collation decides which names are one (charset, collation). */
    private static ?array $collation = null;

    /** The collation names are weighed under, and the weight of a space under it, as hexadecimal ('' where it cannot be told). */
    private static ?array $scale = null;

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
        add_action('wp_login', [self::class, 'forgive'], 10, 2);
        // Two Factor's steps for the code – at the login, and asked again of a logged-in account –
        // before Two Factor checks it (10); and its word that the code was right.
        add_action('login_form_validate_2fa', [self::class, 'refuseCode'], 0);
        add_action('login_form_revalidate_2fa', [self::class, 'refuseRevalidation'], 0);
        add_action('two_factor_user_authenticated', [self::class, 'forgiveCode'], 10, 1);
        add_action('two_factor_user_revalidated', [self::class, 'forgiveCode'], 10, 1);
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
        $name = is_string($username) ? trim($username) : '';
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

        if ($wait === 0 && ! self::unchecked($name)) {
            return $user;
        }

        if ($wait === 0) {
            // A name the brake does not weigh (unchecked()): answered as a failed login without a
            // password check, and counted for the connection.
            return self::turnAway(LoginMessages::neutral(new WP_Error('invalid_username', '')));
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
            // The lock is kept only for the count that follows a failed login (wp_login_failed),
            // judged as wp_authenticate() judges it: nothing at all is a failure, an error is one
            // unless its first code says the name or the password was left empty. Anything else –
            // a login that succeeds may never be announced (wp_login) – lets the lock go now.
            $counted = $user === null || $user === false
                || ($user instanceof WP_Error && ! in_array($user->get_error_code(), ['empty_username', 'empty_password'], true));

            if (! $counted) {
                self::release();
            }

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
        $name = is_string($username) ? trim($username) : '';
        $connection = self::address();

        // Not counted: a login the brake turned away, and Two Factor's answer that codes come too
        // fast – it checked none.
        if ($name === '' || $connection === null || ($error instanceof WP_Error && in_array($error->get_error_code(), [self::LOCKED, 'two_factor_too_fast'], true))) {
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
     * – as typed (an e-mail address, say) and as the account's login name. Not
     * yet where Two Factor still asks for a code: until the code is right, the
     * password alone has proved nothing the brake may forget.
     */
    public static function forgive(mixed $login = '', mixed $user = null): void
    {
        if ($user instanceof \WP_User && TwoFactorRequired::available() && \Two_Factor_Core::is_user_using_two_factor($user->ID)) {
            self::release();

            return;
        }

        self::forgiveNames([self::$given, is_string($login) ? $login : '']);
    }

    /**
     * The code was right: the login is finished, and the failures of the
     * account's names are forgiven – its login name and its e-mail address,
     * whichever was typed at the password.
     */
    public static function forgiveCode(mixed $user = null): void
    {
        if ($user instanceof \WP_User) {
            self::forgiveNames([$user->user_login, $user->user_email]);
        }
    }

    /**
     * Turns the code of a locked name away before Two Factor checks it – as the
     * password is turned away before WordPress checks it. Only for a login in
     * progress, one that carries the nonce Two Factor hands out after the
     * password: Two Factor turns any other request away itself, and answering it
     * here would tell which account belongs to a name somebody locked.
     */
    public static function refuseCode(): void
    {
        $user = get_userdata(absint($_REQUEST['wp-auth-id'] ?? 0));
        $nonce = isset($_REQUEST['wp-auth-nonce']) && is_scalar($_REQUEST['wp-auth-nonce']) ? sanitize_text_field(wp_unslash((string) $_REQUEST['wp-auth-nonce'])) : '';

        if (! $user instanceof \WP_User || $nonce === '' || ! TwoFactorRequired::available()) {
            return;
        }

        self::refuseIfLocked($user, static fn (): bool => self::loginInProgress($user, $nonce));
    }

    /**
     * Whether a nonce is the one Two Factor handed out after the password of this
     * account's login in progress – compared as Two Factor compares it
     * (Two_Factor_Core::verify_login_nonce()), but without what that does
     * besides: for each one that does not match, a line in the error log and an
     * action for audit logs and rate limiters, which Two Factor makes itself
     * right after.
     */
    private static function loginInProgress(\WP_User $user, string $nonce): bool
    {
        $stored = get_user_meta($user->ID, defined('Two_Factor_Core::USER_META_NONCE_KEY') ? \Two_Factor_Core::USER_META_NONCE_KEY : '_two_factor_nonce', true);

        if (! is_array($stored) || ! is_string($stored['key'] ?? null) || ! is_int($stored['expiration'] ?? null) || time() >= $stored['expiration']) {
            return false;
        }

        $message = wp_json_encode(['user_id' => (int) $user->ID, 'expiration' => $stored['expiration'], 'key' => $nonce]);

        return is_string($message) && hash_equals($stored['key'], wp_hash($message, 'nonce'));
    }

    /** The same, where Two Factor asks a logged-in account for its code again. */
    public static function refuseRevalidation(): void
    {
        $user = wp_get_current_user();

        if ($user->exists()) {
            self::refuseIfLocked($user);
        }
    }

    /** @param ?callable(): bool $genuine whether the request may be answered at all */
    private static function refuseIfLocked(\WP_User $user, ?callable $genuine = null): void
    {
        $connection = self::address();

        if ($connection === null) {
            return;
        }

        $wait = Attempts::waitFor(get_transient(self::key($connection)), self::nameKey($user->user_login), time());

        if ($wait > 0 && ($genuine === null || $genuine())) {
            wp_die(self::message($wait), 'Anmeldung gesperrt', ['response' => 429]);
        }
    }

    /** @param list<?string> $names */
    private static function forgiveNames(array $names): void
    {
        $connection = self::address();

        if ($connection !== null && self::forgives() && self::hold($connection)) {
            $key = self::key($connection);
            $state = get_transient($key);

            foreach (array_unique(array_filter($names, static fn (?string $name): bool => is_string($name) && trim($name) !== '')) as $name) {
                $state = Attempts::succeededWith($state, self::nameKey(trim($name)));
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

        self::store($key, Attempts::succeededWith(get_transient($key), self::nameKey(trim($name))), time());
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
        return self::turnAway(new WP_Error(self::LOCKED, self::message($wait)));
    }

    /** Answers a login with an error, WordPress' password checks taken out until answer() has run. */
    private static function turnAway(WP_Error $refusal): WP_Error
    {
        foreach (self::PASSWORD_CHECKS as $check) {
            $priority = has_filter('authenticate', $check);

            if ($priority !== false) {
                remove_filter('authenticate', $check, $priority);
                self::$skipped[$check] = $priority;
            }
        }

        return self::$refusal = $refusal;
    }

    /**
     * Whether a login with a name ends before its password is checked: where the
     * name is longer than any login name or e-mail address (LONGEST), or where
     * WordPress would change it once more when it looks up the account. It passes
     * the name through sanitize_user() in wp_authenticate() and again in
     * get_user_by(), and the two are not always the same: "kunde%%4141" reaches
     * the brake as "kunde%41" and is looked up as "kunde". No login name WordPress
     * keeps and no e-mail address typed as it is stored changes a second time;
     * every other name gets to the password check as the very name WordPress
     * looks up – the one the brake weighs.
     */
    private static function unchecked(string $name): bool
    {
        return mb_strlen($name, 'UTF-8') > self::LONGEST || sanitize_user($name) !== $name;
    }

    /** What a refused login is told: that it is too many, and how long to wait. */
    private static function message(int $wait): string
    {
        $minutes = max(1, (int) ceil($wait / 60));

        return sprintf(
            'Zu viele fehlgeschlagene Anmeldungen. Bitte versuchen Sie es in %s noch einmal. <a href="%s">Passwort vergessen?</a>',
            $minutes === 1 ? 'einer Minute' : $minutes.' Minuten',
            esc_url(wp_lostpassword_url()),
        );
    }

    /** Name of the transient (and of the database's lock) for a connection. */
    private static function key(string $connection): string
    {
        return self::PREFIX.wp_hash('connection '.$connection);
    }

    /**
     * How a name appears in a connection's state: a hash, never the name – of
     * the name's weight under the users table's collation (or one that takes
     * still more names for one: weight()), so that every spelling the database
     * takes for one name is one key.
     */
    private static function nameKey(string $name): string
    {
        // Names that never get to a password check (unchecked()) share one key, and the database
        // is not asked about them.
        if (self::unchecked($name)) {
            return substr(wp_hash('name unchecked'), 0, 20);
        }

        // The database compares names as if the shorter were filled up with spaces, so a no-break
        // space, an ideographic space and the others that weigh like a space make no new name at
        // the end of one – but its weight keeps them. They go before weighing.
        $name = preg_replace('/[\s\p{Zs}]+$/u', '', $name) ?? $name;
        $weight = self::weight($name);

        // Where the database cannot weigh it, the brake's own spelling rules; a name that keeps
        // nothing under them is still a name: all such names share one key.
        $basis = $weight !== null ? 'weight '.$weight : 'spelling '.(LoginKeys::name($name) ?: "\u{FFFD}");

        return substr(wp_hash('name '.$basis), 0, 20);
    }

    /**
     * The database's weight of a name under the collation by which WordPress
     * finds accounts (the users table's login column), as hexadecimal; null where
     * the database cannot tell (not MySQL or MariaDB, say).
     */
    private static function weight(string $name): ?string
    {
        global $wpdb;

        // A database that cannot answer these is no error of the login: no message on the page.
        $quiet = $wpdb->suppress_errors(true);
        $scale = self::scale();
        $weight = null;

        if ($scale !== null) {
            [$charset, $collation, $by, $space] = $scale;
            $weight = self::weigh($charset, $by, $name);

            // A collation of several levels without a sibling to weigh by (Thai, say): the end of the
            // name is taken off by the database's own comparison – the shortest beginning of the name it
            // still takes for the whole, found by halving however long the name – and what is left weighed.
            if ($space === '' && is_string($weight)) {
                $same = static fn (string $one, string $other): bool => (string) $wpdb->get_var($wpdb->prepare("SELECT CONVERT(%s USING {$charset}) COLLATE {$collation} = CONVERT(%s USING {$charset}) COLLATE {$collation}", $one, $other)) === '1';
                [$shortest, $longest] = [0, mb_strlen($name, 'UTF-8')];

                while ($shortest < $longest) {
                    $half = intdiv($shortest + $longest, 2);

                    if ($same(mb_substr($name, 0, $half, 'UTF-8'), $name)) {
                        $longest = $half;
                    } else {
                        $shortest = $half + 1;
                    }
                }

                $weight = self::weigh($charset, $by, mb_substr($name, 0, $longest, 'UTF-8'));
            }

            // The database compares names as if the shorter were filled up with spaces: whatever
            // weighs like a space at the end of a name – with or without characters it ignores in
            // between – makes no new name, but the weight keeps it. Taken off by its weight.
            while (is_string($weight) && $space !== '' && str_ends_with($weight, $space)) {
                $weight = substr($weight, 0, -strlen($space));
            }
        }

        $wpdb->suppress_errors($quiet);

        return $weight;
    }

    /**
     * How names are weighed: [character set and collation of the users table's
     * login column, the collation names are weighed under, the weight of a space
     * under it ('' where it cannot be told)]; null where the database cannot tell
     * (not MySQL or MariaDB, say). Asks the database once per request; errors
     * are its caller's to keep quiet.
     *
     * Weighed under the column's own collation where a space can be weighed
     * there. One that weighs several levels (the uca1400 ones accent- or
     * case-sensitive) cannot be used so: its space cannot be told, and its weight
     * keeps what its comparison passes over (under "_ai_cs", marks inside a name:
     * "k̅unde" is "kunde"). Its sibling that compares the base letters only
     * ("_ai_ci") takes every two names it takes for one for one as well – and
     * some it tells apart: forgives() says what follows from that.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}|null
     */
    private static function scale(): ?array
    {
        global $wpdb;

        if (self::$collation === null) {
            $column = $wpdb->get_row($wpdb->prepare(
                'SELECT CHARACTER_SET_NAME AS charset, COLLATION_NAME AS collation FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
                $wpdb->users,
                'user_login',
            ), ARRAY_A);

            // Names of a character set and a collation, nothing else, go into the queries.
            self::$collation = is_array($column) && preg_match('/^\w+$/', (string) $column['charset']) === 1 && preg_match('/^\w+$/', (string) $column['collation']) === 1
                ? [$column['charset'], $column['collation']]
                : [];
        }

        if (self::$collation === []) {
            return null;
        }

        [$charset, $collation] = self::$collation;

        if (self::$scale === null) {
            self::$scale = [$collation, self::spaceUnder($charset, $collation)];
            $coarse = (string) preg_replace('/(?:_nopad)?_a[is]_c[is]$/', '_ai_ci', $collation);

            if (self::$scale[1] === '' && $coarse !== $collation && ($space = self::spaceUnder($charset, $coarse)) !== '') {
                self::$scale = [$coarse, $space];
            }
        }

        return [$charset, $collation, self::$scale[0], self::$scale[1]];
    }

    /**
     * Whether a successful login may forgive the failures of the names it was
     * made with: only where names are weighed under the column's own collation.
     * Where they are weighed by its coarser sibling (scale()), or where the
     * database cannot weigh them at all (the brake's own spelling rules), one key
     * can hold the failures of another account – "Opfer" beside "opfer" under a
     * case-sensitive collation – and a login to the one would forgive the other.
     */
    private static function forgives(): bool
    {
        global $wpdb;

        $quiet = $wpdb->suppress_errors(true);
        $scale = self::scale();
        $wpdb->suppress_errors($quiet);

        return $scale !== null && $scale[2] === $scale[1];
    }

    /** The database's weight of a text under a collation, as hexadecimal; null where it cannot tell. */
    private static function weigh(string $charset, string $collation, string $text): ?string
    {
        global $wpdb;

        $weight = $wpdb->get_var($wpdb->prepare("SELECT HEX(WEIGHT_STRING(CONVERT(%s USING {$charset}) COLLATE {$collation}))", $text));

        return is_string($weight) ? $weight : null;
    }

    /**
     * The weight of a space under a collation: what " x" weighs more than "x" – a
     * space in front, where no collation joins it to the letter (in Danish, "aa"
     * is one letter: å). '' where that is no beginning of the other (a collation
     * of several levels) or where the database cannot tell.
     */
    private static function spaceUnder(string $charset, string $collation): string
    {
        $spaced = (string) self::weigh($charset, $collation, ' x');
        $plain = (string) self::weigh($charset, $collation, 'x');

        return $plain !== '' && strlen($spaced) > strlen($plain) && str_ends_with($spaced, $plain) ? substr($spaced, 0, -strlen($plain)) : '';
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
