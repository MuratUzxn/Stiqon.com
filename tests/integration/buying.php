<?php
/**
 * What the theme adds to WooCommerce's cart, checkout and e-mails, in cases the
 * example shop does not have and a browser test would have to build first: a
 * variation that leaves an option open, a variation with a name of its own, an
 * order in several parcels, shipping that differs inside the country.
 *
 *   tools/dev/wp.sh eval-file tests/integration/buying.php
 */

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

$variation = static fn (string $sku): ?WC_Product => ($product = wc_get_product(wc_get_product_id_by_sku($sku))) instanceof WC_Product ? $product : null;
$vinyl = $variation('beispiel-runde-sticker-vinyl-5-cm-100');
$kraft = $variation('beispiel-runde-sticker-kraftpapier-5-cm-100');

if ($vinyl === null || $kraft === null) {
    WP_CLI::error('The example assortment has no round sticker on vinyl and on kraft paper, 5 cm, 100 pieces.');
}

$picture = static fn (WC_Product $product, array $chosen): string => (string) apply_filters('woocommerce_cart_item_thumbnail', 'PHOTO', ['data' => $product, 'variation' => $chosen, 'quantity' => 1], 'row');
$asChosen = static fn (string $material): array => ['attribute_pa_material' => $material, 'attribute_pa_groesse' => '5-cm', 'attribute_pa_auflage' => '100'];

// A row of the cart is drawn as it was chosen.
$expect(str_contains($picture($kraft, $asChosen('kraftpapier')), 'Runde Sticker, Kraftpapier'), 'A sticker on kraft paper is not drawn on kraft paper in the cart.');

// A variation can leave an option open ("beliebig"): then the choice is in the row, not in the variation.
$open = $variation('beispiel-runde-sticker-vinyl-5-cm-100');
$open->set_attributes(['pa_material' => '', 'pa_groesse' => '5-cm', 'pa_auflage' => '100']);
$expect(str_contains($picture($open, $asChosen('kraftpapier')), 'Runde Sticker, Kraftpapier'), 'A variation with its material left open is not drawn in the material the customer chose.');
$expect(str_contains($picture($open, $asChosen('holografisch')), 'Runde Sticker, Holografische Folie'), 'A variation with its material left open ignores the choice "holografisch".');

// The same at the checkout, where the drawing comes in through another filter.
$atCheckout = (string) apply_filters('woocommerce_checkout_cart_item_quantity', ' × 1', ['data' => $open, 'variation' => $asChosen('kraftpapier'), 'quantity' => 1], 'row');
$expect(str_contains($atCheckout, 'Runde Sticker, Kraftpapier'), 'At the checkout a variation with its material left open is not drawn in the material the customer chose.');

// Another plugin may drop a variation by handing back false or nothing; the theme passes that on.
$expect(apply_filters('woocommerce_available_variation', false, $kraft->get_parent_id() ? wc_get_product($kraft->get_parent_id()) : null, $kraft) === false, 'A variation another plugin dropped with false breaks or comes back.');
$expect(! array_key_exists('stiqon_net_price', (array) apply_filters('woocommerce_available_variation', [], null, $kraft)), 'A variation another plugin emptied comes back with a net price.');

// What counts as shop content on a written page: every shortcode and block of WooCommerce or Germanized.
foreach (['[sale_products]', '[featured_products limit="4"]', '[woocommerce_cart]', '<!-- wp:woocommerce/cart /-->', '<!-- wp:block {"ref":12} /-->'] as $content) {
    $expect(stiqon_content_holds_shop_content($content), "Not taken for shop content: {$content}");
}

foreach (['Nur Text.', '[gallery ids="1"]', '[sale]'] as $content) {
    $expect(! stiqon_content_holds_shop_content($content), "Taken for shop content: {$content}");
}

// A customer whose account keeps a delivery address of its own gets it at the checkout.
$keep = [WC()->customer, get_current_user_id()];
wp_set_current_user((int) (get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0] ?? 0));
WC()->customer = new WC_Customer();
WC()->customer->set_billing_address_1('Musterstraße 1');
WC()->customer->set_shipping_address_1('Paketweg 9');
$expect((bool) apply_filters('woocommerce_ship_to_different_address_checked', 0), 'A delivery address of its own, kept in the account, is not used at the checkout.');
WC()->customer->set_shipping_address_1('Musterstraße 1');
$expect(! apply_filters('woocommerce_ship_to_different_address_checked', 0), 'The box for a delivery address is ticked although it is the billing address.');
[WC()->customer, $user] = $keep;
wp_set_current_user($user);

// Mails keep emoji as text instead of pictures from WordPress.org.
$expect(has_filter('wp_mail', 'wp_staticize_emoji_for_email') === false, 'Emoji in mails become pictures loaded from WordPress.org.');

// What a variation fixes stays fixed, whatever a row claims.
$expect(str_contains($picture($vinyl, $asChosen('kraftpapier')), 'Runde Sticker, Weißes Vinyl'), 'A variation on vinyl is drawn in another material because the row says so.');

// The drawing is named after the product, also when the variation carries a name of its own.
$named = $variation('beispiel-runde-sticker-kraftpapier-5-cm-100');
$named->set_name('Runde Sticker - Kraftpapier, 5 cm, 100 Stück');
$drawn = stiqon_product_view($named);
$expect(str_contains($drawn, 'Runde Sticker, Kraftpapier') && ! str_contains($drawn, 'Runde Sticker - Kraftpapier'), 'The drawing of a variation repeats the options its name carries.');

// The cart lists no cards of WooCommerce's own.
$expect(has_action('woocommerce_cart_collaterals', 'woocommerce_cross_sell_display') === false, 'The cart still shows WooCommerce\'s list of cross-sells.');

// E-mails list their rows without pictures: those about an order, and Germanized's about a withdrawal.
foreach (['woocommerce_email_order_items_args', 'eu_owb_woocommerce_email_withdrawal_items_args', 'woocommerce_email_fulfillment_items_args'] as $filter) {
    $expect((apply_filters($filter, ['show_image' => true])['show_image'] ?? null) === false, "Rows of e-mails keep their pictures ({$filter}).");
}

// One parcel is "Versand"; several keep the names WooCommerce gives them.
$expect(apply_filters('woocommerce_shipping_package_name', 'Sendung', 0, [], 1) === 'Versand', 'A single parcel is not headed "Versand".');
$expect(apply_filters('woocommerce_shipping_package_name', 'Sendung 1', 0, [], 2) === 'Sendung 1' && apply_filters('woocommerce_shipping_package_name', 'Sendung 2', 1, [], 2) === 'Sendung 2', 'Of two parcels one is not headed as WooCommerce names it.');

// One country, one price everywhere in it: the cart has nothing to add about shipping …
$hint = 'Versandoptionen werden während des Bezahlvorgangs aktualisiert.';
$expect(! stiqon_shipping_differs_within_a_country() && str_contains((string) apply_filters('woocommerce_shipping_estimate_html', $hint), 'stiqon-nothing-to-add'), 'The cart keeps WooCommerce\'s hint although shipping costs the same everywhere.');

// … but says that the price can change where a part of the country is charged differently.
$islands = new WC_Shipping_Zone();
$islands->set_zone_name('Inseln (Prüfung)');
$islands->add_location('25980', 'postcode');
$islands->save();

try {
    $expect(stiqon_shipping_differs_within_a_country() && apply_filters('woocommerce_shipping_estimate_html', $hint) === $hint, 'With a zone drawn by postcodes the cart no longer says that shipping can change at the checkout.');
} finally {
    $islands->delete();
}

// On a page of the shop, a stylesheet that depends on WooCommerce's does not bring WooCommerce's back.
$GLOBALS['stiqon_shop_page'] = true;
wp_register_style('stiqon-probe', false, ['woocommerce-general']);
wp_enqueue_style('stiqon-probe');
do_action('wp_enqueue_scripts');
ob_start();
wp_print_styles();
$printed = (string) ob_get_clean();
unset($GLOBALS['stiqon_shop_page']);
$expect(isset(wp_styles()->registered['woocommerce-general']) && ! str_contains($printed, 'woocommerce.css'), 'On a page of the shop a stylesheet that depends on WooCommerce\'s brings WooCommerce\'s back.');

// The bank details of an order paid in advance end with what a transfer asks for besides the
// account: the amount and the order's number – set as it is, whatever WordPress makes of such
// text elsewhere. A shop that names its bank in the sentence above instead gets no list at all.
$gateway = WC()->payment_gateways()->payment_gateways()['bacs'] ?? null;
$order = wc_create_order();
$order->add_product($vinyl, 1);
$order->calculate_totals();
$order->save();

$numbered = static fn (): string => '2026x0042 - B';
$bank = static function () use ($gateway, $order): string {
    ob_start();
    $gateway->thankyou_page($order->get_id());

    return (string) ob_get_clean();
};

$before = get_current_user_id();
// The line of the order whose product a check below takes away.
$gone = 0;
$without = static function (mixed $product, mixed $item) use (&$gone): mixed {
    return $item instanceof WC_Order_Item && $item->get_id() === $gone ? false : $product;
};

try {
    if (! $gateway instanceof WC_Gateway_BACS) {
        $problems[] = 'The shop has no payment in advance to check the bank details of.';
    } else {
        $total = html_entity_decode(wp_strip_all_tags(wc_price((float) $order->get_total())), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $expect(str_contains($bank(), '<li class="amount">Betrag: <strong>'.$total.'</strong></li>'), 'The bank details do not name the amount to transfer.');
        $expect(str_contains(wp_strip_all_tags($bank()), 'Verwendungszweck: Bestellung '.$order->get_order_number()), 'The bank details do not name the order as the purpose of the transfer.');

        add_filter('woocommerce_order_number', $numbered);
        $expect(str_contains(wp_strip_all_tags($bank()), 'Verwendungszweck: Bestellung 2026x0042 - B'), 'An order number such as "2026x0042 - B" is not given as it is in the bank details.');
        remove_filter('woocommerce_order_number', $numbered);

        add_filter('woocommerce_bacs_accounts', '__return_empty_array');
        $expect(! str_contains($bank(), 'woocommerce-bacs-bank-details'), 'Without an account the bank details are printed all the same.');
        remove_filter('woocommerce_bacs_accounts', '__return_empty_array');

        $empty = static fn (): array => [['account_name' => '', 'account_number' => '', 'bank_name' => '', 'sort_code' => '', 'iban' => '', 'bic' => '']];
        add_filter('woocommerce_bacs_accounts', $empty);
        $expect(! str_contains($bank(), 'woocommerce-bacs-bank-details'), 'An account without a single entry is printed with amount and purpose alone.');
        remove_filter('woocommerce_bacs_accounts', $empty);
    }

    // A line of the order is drawn as the cart drew it, in the account's overview too. Once its
    // product is deleted the overview still shows the order, without a place for the drawing
    // (inc/orders.php). A deleted product is what the line then hands out: none.
    $customer = (int) (get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0] ?? 0);
    $line = current($order->get_items());
    $overview = static function (): string {
        ob_start();
        do_action('woocommerce_account_dashboard');

        return (string) ob_get_clean();
    };

    $order->set_customer_id($customer);
    $order->save();
    wp_set_current_user($customer);

    $expect(str_contains(stiqon_order_item_view($line), 'Runde Sticker'), 'A line of an order is not drawn as the cart drew it.');
    $expect(str_contains($overview(), '<ul class="mt-5'), 'The account\'s overview does not draw the products of the last order.');

    add_filter('woocommerce_order_item_product', '__return_false');
    $card = $overview();
    $expect(stiqon_order_item_view($line) === '', 'A line whose product is gone is drawn all the same.');
    $expect(str_contains($card, 'Bestellung Nr. '.$order->get_order_number()), 'The account\'s overview leaves out the last order once a product of it is gone.');
    $expect(! str_contains($card, '<ul class="mt-5'), 'The account\'s overview keeps a place for the drawing of a product that is gone.');
    remove_filter('woocommerce_order_item_product', '__return_false');

    // Four drawings at most, and what they leave out is counted. A line that cannot be drawn gives
    // its place to the next one: of six lines with the second gone, four are drawn and two counted.
    for ($added = 0; $added < 5; $added++) {
        $order->add_product($vinyl, 1);
    }

    $order->save();
    $lines = array_keys($order->get_items());
    $gone = $lines[1];
    add_filter('woocommerce_order_item_product', $without, 10, 2);
    $card = $overview();
    $expect(substr_count($card, '<li class="w-20 ') === 4, 'Of six lines, one of them gone, the account\'s overview draws '.substr_count($card, '<li class="w-20 ').', not four.');
    $expect(str_contains($card, 'und 2 weitere Produkte'), 'Of six lines, one of them gone, the account\'s overview does not count the two it does not draw.');
    remove_filter('woocommerce_order_item_product', $without, 10);

    $order->remove_item($lines[5]);
    $order->save();
    $card = $overview();
    $expect(substr_count($card, '<li class="w-20 ') === 4 && str_contains($card, 'und ein weiteres Produkt'), 'Of five lines the account\'s overview does not draw four and name the fifth.');
} finally {
    remove_filter('woocommerce_order_number', $numbered);
    remove_filter('woocommerce_order_item_product', '__return_false');
    remove_filter('woocommerce_order_item_product', $without, 10);
    wp_set_current_user($before);
    $order->delete(true);
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('Cart, checkout and e-mails hold in the cases the example shop does not have.');
