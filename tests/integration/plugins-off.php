<?php
/**
 * The theme while a plugin it builds on is switched off – by an owner looking
 * for a fault, or after an update that failed. The README promises that pages
 * still render then. This checks what is not a page: the requests WooCommerce
 * answers itself, and what the footer of every page needs.
 *
 *   tools/dev/wp.sh --skip-plugins=stiqon-shop eval-file tests/integration/plugins-off.php shop-plugin
 *   tools/dev/wp.sh --skip-plugins=woocommerce,woocommerce-germanized eval-file tests/integration/plugins-off.php woocommerce
 *   tools/dev/wp.sh --skip-plugins=two-factor eval-file tests/integration/plugins-off.php two-factor
 */

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

$state = $args[0] ?? '';

if ($state === 'shop-plugin') {
    if (function_exists('stiqon_product_view') || ! function_exists('WC')) {
        WP_CLI::error('Run this with --skip-plugins=stiqon-shop: the shop plugin has to be off and WooCommerce on.');
    }

    // WooCommerce answers its own requests – the overview the checkout fetches right after
    // loading, the cart's refresh – before a page is drawn, like this command line. The rows
    // then come without drawings; they must not end the request.
    $row = ['data' => wc_get_products(['type' => 'variation', 'limit' => 1])[0] ?? null, 'variation' => [], 'quantity' => 1];

    try {
        $expect(apply_filters('woocommerce_cart_item_thumbnail', 'PHOTO', $row, 'row') === 'PHOTO', 'Without the shop plugin the picture of a row in the cart is not left as WooCommerce made it.');
        // (Germanized adds to this one as well, so it does not come back unchanged.)
        $counted = apply_filters('woocommerce_checkout_cart_item_quantity', '× 1', $row, 'row');
        $expect(is_string($counted) && str_contains($counted, '× 1') && ! str_contains($counted, 'stiqon-order-drawing'), 'Without the shop plugin the row of an order at the checkout gets a place for a drawing that cannot be made.');
    } catch (Throwable $error) {
        $problems[] = 'Without the shop plugin a row of the cart ends the request: '.$error->getMessage();
    }
} elseif ($state === 'woocommerce') {
    if (function_exists('WC') || ! function_exists('stiqon_product_view')) {
        WP_CLI::error('Run this with --skip-plugins=woocommerce,woocommerce-germanized: WooCommerce off, the shop plugin on.');
    }

    // WordPress keeps the shop plugin active when WooCommerce's folder is gone. An
    // area page asks it for its products; there are none to show, and no error.
    try {
        $expect(is_array(stiqon_gallery('sticker')), 'Without WooCommerce the shop plugin hands an area page no gallery.');
    } catch (Throwable $error) {
        $problems[] = 'Without WooCommerce an area page ends in an error: '.$error->getMessage();
    }

    // Who runs the site and how it treats data has to stay within reach on every page.
    $labels = array_column(stiqon_legal_links(), 'label');
    $expect(in_array('Impressum', $labels, true) && in_array('Datenschutzerklärung', $labels, true), 'Without WooCommerce the footer does not link imprint and privacy policy, but: '.implode(', ', $labels).'.');
    $expect(stiqon_cart_link() === null, 'Without WooCommerce the header still offers a cart.');
} elseif ($state === 'two-factor') {
    if (class_exists('Two_Factor_Core') || ! class_exists(\Stiqon\Shop\Security\TwoFactorRequired::class)) {
        WP_CLI::error('Run this with --skip-plugins=two-factor: Two Factor off, the shop plugin on.');
    }

    require_once ABSPATH.'wp-admin/includes/user.php';

    // Nobody is sent to set up a second factor that cannot be set up: the administration stays usable...
    $id = wp_insert_user(['user_login' => 'ohne-zweiten-faktor-'.strtolower(wp_generate_password(8, false, false)), 'user_pass' => wp_generate_password(24), 'role' => 'shop_manager']);

    if (is_wp_error($id)) {
        WP_CLI::error('Could not create a shop manager: '.$id->get_error_message());
    }

    $manager = new WP_User($id);
    $expect(\Stiqon\Shop\Security\TwoFactorRequired::required($manager) && ! \Stiqon\Shop\Security\TwoFactorRequired::outstanding($manager), 'Without Two Factor a shop manager would be sent to set up a second factor nobody can set up.');
    wp_delete_user($id);

    // ...and says plainly that logins go by password alone.
    $administrator = get_users(['role' => 'administrator', 'number' => 1])[0] ?? null;
    wp_set_current_user($administrator?->ID ?? 0);
    ob_start();
    \Stiqon\Shop\Security\TwoFactorRequired::explain();
    $notice = (string) ob_get_clean();
    wp_set_current_user(0);

    $expect(str_contains($notice, 'Two Factor') && str_contains($notice, 'nur mit ihrem Passwort'), 'Without Two Factor the administration does not say that logins go by password alone.');
} else {
    WP_CLI::error('Say which plugins are off: "shop-plugin", "woocommerce" or "two-factor".');
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success([
    'shop-plugin' => 'Without the shop plugin WooCommerce\'s own requests still answer.',
    'woocommerce' => 'Without WooCommerce the footer still names who runs the site.',
    'two-factor' => 'Without Two Factor the administration stays usable and says what is missing.',
][$state]);
