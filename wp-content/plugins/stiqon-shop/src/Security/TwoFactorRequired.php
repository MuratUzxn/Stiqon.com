<?php

namespace Stiqon\Shop\Security;

use WP_User;

/**
 * Everyone who may do more than a customer – administrators, shop managers,
 * editors – logs in with a second factor from the plugin "Two Factor": an
 * authenticator app, or codes by e-mail, with backup codes for emergencies.
 * Until an account has set one up, every page of the administration leads to
 * the account's profile, where it is set up; from then on Two Factor asks for
 * the code at every login. Customers are not affected.
 *
 * Why not turn such a login away instead: Two Factor can only refuse an account
 * without a method at the login (filter "two_factor_is_required_for_user"), and
 * a new account could then never get in to set one up. Until the setup, the
 * password alone protects an account – which is why it comes first, and why the
 * check before opening the shop asks for every account (W5, part 2).
 *
 * Without Two Factor nothing is enforced: the administration says so plainly,
 * and the shop keeps working.
 *
 * The moment an account gets its first second factor, every other session of
 * it ends – a password stolen before the setup must not keep its cookie – and
 * the session that set the factor up counts as one that went through it, so
 * the backup codes can be made right away. Two Factor does both when a factor
 * is switched on in the profile form, but not when the authenticator app is
 * set up with its button "Bestätigen", the way everybody does it.
 *
 * The moment an account loses its last second factor – another administrator
 * resets it after a phone went missing, or "wp two-factor disable" does, or the
 * app is reset where only used-up recovery codes remain – every session of it
 * ends as well, but the one that removed it: a lost phone must not stay logged
 * in and set up a factor of its own. Both are judged as Two Factor judges a
 * login: by the methods it can still ask for, not by the ticks in the profile.
 */
final class TwoFactorRequired
{
    /** Two Factor's method for trying things out: a button instead of a code. */
    private const NO_FACTOR = 'Two_Factor_Dummy';

    /** Where Two Factor keeps an account's switched-on methods (Two_Factor_Core::ENABLED_PROVIDERS_USER_META_KEY). */
    private const METHODS = '_two_factor_enabled_providers';

    /**
     * What Two Factor reads to know whether it can ask an account for a second
     * factor: the switched-on methods, the app's secret, the recovery codes left.
     * Resetting the app changes the first two; using up the codes the third.
     */
    private const FACTOR_KEYS = [self::METHODS, '_two_factor_totp_key', '_two_factor_backup_codes'];

    /** Whether each account being changed had a second factor before the change. */
    private static array $hadFactor = [];

    public static function register(): void
    {
        // Two Factor offers its test method whenever WP_DEBUG is on – also on a live site
        // where somebody switched it on to look for a fault.
        add_filter('two_factor_providers', [self::class, 'withoutTestMethod'], 100);
        add_action('admin_init', [self::class, 'leadToSetup'], 0);
        add_action('admin_notices', [self::class, 'explain']);

        add_action('add_user_meta', [self::class, 'beforeAdding'], 10, 2);
        add_action('update_user_meta', [self::class, 'beforeUpdating'], 10, 3);
        add_action('delete_user_meta', [self::class, 'beforeDeleting'], 10, 3);
        add_action('added_user_meta', [self::class, 'afterSaving'], 10, 4);
        add_action('updated_user_meta', [self::class, 'afterSaving'], 10, 4);
        add_action('deleted_user_meta', [self::class, 'afterDeleting'], 10, 3);
    }

    public static function beforeAdding(mixed $userId, mixed $key): void
    {
        self::remember($userId, $key);
    }

    public static function beforeUpdating(mixed $metaId, mixed $userId, mixed $key): void
    {
        self::remember($userId, $key);
    }

    public static function beforeDeleting(mixed $metaIds, mixed $userId, mixed $key): void
    {
        self::remember($userId, $key);
    }

    private static function remember(mixed $userId, mixed $key): void
    {
        if (in_array($key, self::FACTOR_KEYS, true) && is_numeric($userId)) {
            self::$hadFactor[(int) $userId] = self::hasFactor((int) $userId);
        }
    }

    public static function afterSaving(mixed $metaId, mixed $userId, mixed $key, mixed $value): void
    {
        self::afterChange($userId, $key);
    }

    public static function afterDeleting(mixed $metaIds, mixed $userId, mixed $key): void
    {
        self::afterChange($userId, $key);
    }

    /**
     * After a change to what makes an account's second factor: if it had none
     * before and has one now, its other sessions end, and the current one – if it
     * is that account's – counts as having gone through the second factor. If it
     * had one and has none now, its sessions end but the current one.
     */
    private static function afterChange(mixed $userId, mixed $key): void
    {
        if (! in_array($key, self::FACTOR_KEYS, true) || ! is_numeric($userId)) {
            return;
        }

        $userId = (int) $userId;
        $before = self::$hadFactor[$userId] ?? null;

        unset(self::$hadFactor[$userId]);

        if ($before === null) {
            return;
        }

        $now = self::hasFactor($userId);

        if ($before && ! $now) {
            self::endSessionsBut($userId);

            return;
        }

        if ($before || ! $now) {
            return;
        }

        if (get_current_user_id() !== $userId) {
            \WP_Session_Tokens::get_instance($userId)->destroy_all();

            return;
        }

        wp_destroy_other_sessions();

        if (self::available() && method_exists('Two_Factor_Core', 'update_current_user_session')) {
            \Two_Factor_Core::update_current_user_session(['two-factor-provider' => '', 'two-factor-login' => time()]);
        }
    }

    /**
     * Whether Two Factor can ask the account for a second factor: a method that
     * is switched on and can be used – an app with its secret, recovery codes
     * that are left, codes by e-mail. A list of methods none of which Two Factor
     * knows any more counts as one: Two Factor then refuses the login rather than
     * let it through with the password alone. Without Two Factor: whether a
     * method is switched on.
     */
    private static function hasFactor(int $userId): bool
    {
        if (self::available() && method_exists('Two_Factor_Core', 'get_available_providers_for_user')) {
            $available = \Two_Factor_Core::get_available_providers_for_user($userId);

            return ! is_array($available) || $available !== [];
        }

        return ! self::none(get_user_meta($userId, self::METHODS, true));
    }

    /** Ends every session of an account but the one of the request, if that is the account's. */
    private static function endSessionsBut(int $userId): void
    {
        if (get_current_user_id() === $userId) {
            wp_destroy_other_sessions();

            return;
        }

        \WP_Session_Tokens::get_instance($userId)->destroy_all();
    }

    /** Whether a stored list of methods names none. */
    private static function none(mixed $methods): bool
    {
        return ! is_array($methods) || array_filter($methods, static fn (mixed $method): bool => is_string($method) && $method !== '') === [];
    }

    /** Whether the plugin "Two Factor" is active. */
    public static function available(): bool
    {
        return class_exists('Two_Factor_Core');
    }

    /** Whether an account has to log in with a second factor. */
    public static function required(WP_User $user): bool
    {
        $staff = $user->exists() && ($user->has_cap('edit_posts') || $user->has_cap('manage_woocommerce'));

        /**
         * Whether an account has to log in with a second factor. Only the local
         * development sites lift it, for their own administrator.
         *
         * @param bool    $required True for everyone who may do more than a customer.
         * @param WP_User $user
         */
        return (bool) apply_filters('stiqon_two_factor_required', $staff, $user);
    }

    /** Whether an account still has to set up its second factor. */
    public static function outstanding(WP_User $user): bool
    {
        return self::available() && self::required($user) && ! \Two_Factor_Core::is_user_using_two_factor($user->ID);
    }

    public static function withoutTestMethod(mixed $providers): mixed
    {
        if (is_array($providers)) {
            unset($providers[self::NO_FACTOR]);
        }

        return $providers;
    }

    /**
     * Every page of the administration but the profile leads an account that
     * has not set up its second factor to the profile. Requests in the
     * background – the administration's own (admin-ajax.php), the REST
     * interface the setup itself uses – are left alone.
     */
    public static function leadToSetup(): void
    {
        global $pagenow;

        if (wp_doing_ajax() || $pagenow === 'profile.php' || ! self::outstanding(wp_get_current_user())) {
            return;
        }

        wp_safe_redirect(admin_url('profile.php'));
        exit;
    }

    public static function explain(): void
    {
        global $pagenow;

        if (! self::available()) {
            if (current_user_can('activate_plugins')) {
                printf(
                    '<div class="notice notice-error"><p><strong>Die Zwei-Faktor-Anmeldung ist aus.</strong> Das Plugin „Two Factor“ ist nicht aktiv; bis es wieder läuft, melden sich alle Verwaltungskonten nur mit ihrem Passwort an. <a href="%s">Zu den Plugins</a></p></div>',
                    esc_url(admin_url('plugins.php')),
                );
            }

            return;
        }

        if ($pagenow !== 'profile.php' || ! self::outstanding(wp_get_current_user())) {
            return;
        }

        echo '<div class="notice notice-warning stiqon-two-factor-notice"><p><strong>Bitte richten Sie zuerst die Zwei-Faktor-Anmeldung ein.</strong> ',
            'Wer den Shop verwaltet, meldet sich mit dem Passwort und einem zweiten Faktor an: am besten mit einer ',
            'Authentifizierungs-App auf dem Handy (etwa Google Authenticator, Microsoft Authenticator oder 2FAS), dazu mit ',
            'Wiederherstellungscodes für den Fall, dass das Handy fehlt – nach dem Erzeugen das Häkchen bei „Wiederherstellungscodes aktivieren“ ',
            'setzen und „Profil aktualisieren“, sonst gelten sie nicht. Bis dahin sind die übrigen Seiten der Verwaltung gesperrt.</p>',
            '<p><a class="button button-primary" href="#two-factor-options">Jetzt einrichten</a></p></div>';
    }
}
