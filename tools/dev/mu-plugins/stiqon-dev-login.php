<?php
/**
 * Plugin Name: Stiqon – local logins
 * Description: Two allowances for development and test sites: their own administrator logs in without a second factor, and tests may say which address a login comes from.
 *
 * tools/dev/setup-wordpress.sh links this into development and test sites
 * (wp-content/mu-plugins). It is never part of the shop, and it does nothing
 * on an installation that does not say it is a local one – should it travel to
 * a real site with a copy of wp-content, it must not open anything there.
 */

defined('ABSPATH') || exit;

/**
 * The site's own administrator – the account the setup script marks – logs in
 * with the password alone: the browser tests and the preview log in as it.
 * Every other account that may do more than a customer sets up its second
 * factor as it would in the shop (tests/e2e/security.spec.js does).
 */
add_filter('stiqon_two_factor_required', static function (mixed $required, mixed $user): mixed {
    if (wp_get_environment_type() !== 'local' || ! $user instanceof WP_User) {
        return $required;
    }

    return $required && ! get_user_meta($user->ID, 'stiqon_dev_without_second_factor', true);
}, 10, 2);

/**
 * Every request of a test comes from 127.0.0.1. So that the tests of the login
 * brake neither lock each other out nor the other tests that log in, a test may
 * name the address it stands for, from a range set aside for documentation.
 */
add_filter('stiqon_login_client_address', static function (mixed $address): mixed {
    $claimed = $_SERVER['HTTP_X_STIQON_TEST_ADDRESS'] ?? '';

    if (wp_get_environment_type() !== 'local' || ! is_string($claimed) || filter_var($claimed, FILTER_VALIDATE_IP) === false) {
        return $address;
    }

    return $claimed;
});
