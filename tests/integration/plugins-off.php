<?php
/**
 * The theme while a plugin it builds on is switched off – by an owner looking
 * for a fault, or after an update that failed. The README promises that pages
 * still render then. This checks what is not a page: the requests WooCommerce
 * answers itself, and what the footer of every page needs.
 *
 *   tools/dev/wp.sh --skip-plugins=stiqon-shop eval-file tests/integration/plugins-off.php shop-plugin
 *   tools/dev/wp.sh --skip-plugins=woocommerce,woocommerce-germanized eval-file tests/integration/plugins-off.php woocommerce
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

    // Without the plugin there are no designs: the header must not lead to an address that does not exist.
    $expect(array_column(stiqon_registers(), 'slug') === ['produkte'], 'Without the shop plugin the header still offers the designs.');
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
} else {
    WP_CLI::error('Say which plugins are off: "shop-plugin" or "woocommerce".');
}

// The theme defines stand-ins for the plugin's functions while a page is drawn (inc/plugin-missing.php),
// on template_redirect – which a command line never reaches. They are run here as a page would run them:
// with the plugin off they must be defined, and give what the plugin's own functions give; with it on,
// the plugin's own must stay. A stand-in that redeclares a function, or lacks a key the theme reads,
// otherwise shows only on a page.
$standIns = null;

foreach ($GLOBALS['wp_filter']['template_redirect']->callbacks ?? [] as $callbacks) {
    foreach ($callbacks as $callback) {
        if ($callback['function'] instanceof Closure && str_ends_with((string) (new ReflectionFunction($callback['function']))->getFileName(), 'inc/plugin-missing.php')) {
            $standIns = $callback['function'];
        }
    }
}

$expect($standIns !== null, 'The theme\'s stand-ins for the shop plugin are not hooked to template_redirect.');

if ($standIns !== null) {
    try {
        $standIns();

        $designs = stiqon_designs();
        $expect(array_keys($designs) === ['media', 'occasions', 'selection', 'designs', 'any', 'examples'], 'stiqon_designs() gives the keys '.implode(', ', array_keys($designs)).'.');
        $expect(array_keys($designs['selection']) === ['werbemittel', 'anlass'], 'stiqon_designs() names the filters '.implode(', ', array_keys($designs['selection'])).'.');
        $expect(is_string(stiqon_designs_url()) && stiqon_designs_url() !== '', 'stiqon_designs_url() gives no address.');

        // A shown design where the plugin is on; any post will do for the stand-in.
        $post = $state === 'woocommerce' ? get_post(Stiqon\Shop\Content\Designs::shownIds()[0] ?? 0) : get_page_by_path('sticker');

        if ($post instanceof WP_Post) {
            $design = stiqon_design($post);
            $expect(array_keys($design) === ['design', 'beside'], 'stiqon_design() gives the keys '.implode(', ', array_keys($design)).'.');
            $expect(array_keys($design['design']) === ['id', 'title', 'url', 'image', 'text', 'medium', 'media', 'occasion', 'example'], 'The design of stiqon_design() has the keys '.implode(', ', array_keys($design['design'])).'.');
            $expect(is_array(stiqon_design_area($design['design'])), 'The theme cannot tell where a design leads.');
        } else {
            $problems[] = 'There is no post to try stiqon_design() with.';
        }
    } catch (Throwable $error) {
        $problems[] = 'The theme\'s stand-ins for the shop plugin end in an error: '.$error->getMessage();
    }
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success($state === 'shop-plugin' ? 'Without the shop plugin WooCommerce\'s own requests still answer.' : 'Without WooCommerce the footer still names who runs the site.');
