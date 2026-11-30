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
 */
final class TwoFactorRequired
{
    /** Two Factor's method for trying things out: a button instead of a code. */
    private const NO_FACTOR = 'Two_Factor_Dummy';

    public static function register(): void
    {
        // Two Factor offers its test method whenever WP_DEBUG is on – also on a live site
        // where somebody switched it on to look for a fault.
        add_filter('two_factor_providers', [self::class, 'withoutTestMethod'], 100);
        add_action('admin_init', [self::class, 'leadToSetup'], 0);
        add_action('admin_notices', [self::class, 'explain']);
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
            'Authenticator-App auf dem Handy (etwa Google Authenticator, Microsoft Authenticator oder 2FAS), dazu mit ',
            'Ersatzcodes für den Fall, dass das Handy fehlt. Bis dahin sind die übrigen Seiten der Verwaltung gesperrt.</p>',
            '<p><a class="button button-primary" href="#two-factor-options">Jetzt einrichten</a></p></div>';
    }
}
