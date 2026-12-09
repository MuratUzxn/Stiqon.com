<?php
/**
 * Orders after the purchase: the confirmation, an order in the account, and
 * the account's overview. The cart and the checkout draw what is bought
 * (inc/shop.php); these pages draw what was ordered, the same way.
 */

defined('ABSPATH') || exit;

/**
 * The drawing of one line of an order, as the cart showed it: the variation,
 * and for an option the variation leaves open ("beliebig") what the customer
 * chose. An empty string where the shop cannot draw the product.
 */
function stiqon_order_item_view(mixed $item): string
{
    if (! $item instanceof WC_Order_Item_Product || ! function_exists('stiqon_product_view')) {
        return '';
    }

    $product = $item->get_product();

    if (! $product instanceof WC_Product) {
        return '';
    }

    $chosen = [];

    if ($product instanceof WC_Product_Variation) {
        // An option the variation leaves open is stored on the order's line under
        // its own name, without "attribute_" in front.
        foreach ($product->get_variation_attributes() as $key => $value) {
            $chosen[$key] = $value !== '' ? $value : (string) $item->get_meta(substr($key, strlen('attribute_')));
        }
    }

    return stiqon_product_view($product, array_filter($chosen, 'strlen'));
}

/**
 * The ordered products drawn beside their names, on the confirmation and on an
 * order in the account. Added behind the number, as at the checkout: the name
 * passes the filter for editor content, which takes a drawing apart. Germanized
 * adds to the same place, so the drawing is appended, never put in its stead.
 * E-mails use a filter of their own and stay as they are.
 */
add_filter('woocommerce_order_item_quantity_html', static function (mixed $html, mixed $item): mixed {
    if (! is_string($html) || ! (is_wc_endpoint_url('order-received') || is_wc_endpoint_url('view-order'))) {
        return $html;
    }

    $view = stiqon_order_item_view($item);

    if ($view === '') {
        return $html;
    }

    $tint = stiqon_tint_class(stiqon_product_tint($item->get_product()));

    return $html.'<span class="'.esc_attr('stiqon-order-drawing '.$tint).'" aria-hidden="true">'.$view.'</span>';
}, 10, 2);

/**
 * The account's overview shows the last order below WooCommerce's greeting: what
 * a returning customer most likely comes for. Only what the order itself says –
 * its number, date, state and total – and its products, drawn. A customer
 * without an order sees the overview as before.
 */
add_action('woocommerce_account_dashboard', static function (): void {
    $customer = get_current_user_id();

    if ($customer === 0) {
        return;
    }

    $orders = wc_get_orders(['customer' => $customer, 'limit' => 1, 'type' => 'shop_order']);
    $order = $orders[0] ?? null;

    if (! $order instanceof WC_Order) {
        return;
    }

    // Four drawings at most. A line the shop cannot draw – its product was deleted
    // since – gives its place to the next one instead of taking one of the four.
    $items = $order->get_items();
    $drawings = '';
    $drawn = 0;

    foreach ($items as $item) {
        if ($drawn === 4) {
            break;
        }

        $view = stiqon_order_item_view($item);

        if ($view === '') {
            continue;
        }

        // The card lies on mist: a product of no area on paper.
        $tint = $item instanceof WC_Order_Item_Product ? stiqon_product_tint($item->get_product()) : 'mist';
        $drawings .= '<li class="'.esc_attr('w-20 rounded-control p-2 '.($tint === 'mist' ? 'bg-paper' : stiqon_tint_class($tint))).'">'.$view.'</li>';
        $drawn++;
    }

    // What the drawings leave out is counted, so that they do not pass for the whole order.
    $rest = count($items) - $drawn;

    if ($drawings !== '' && $rest > 0) {
        $drawings .= '<li class="text-label flex items-center text-muted">'.esc_html($rest === 1 ? 'und ein weiteres Produkt' : sprintf('und %d weitere Produkte', $rest)).'</li>';
    }

    $created = $order->get_date_created();
    ?>
    <section class="mt-10 rounded-tile bg-mist p-6 lg:p-8" aria-labelledby="letzte-bestellung">
        <h2 id="letzte-bestellung" class="text-heading">Ihre letzte Bestellung</h2>
        <?php
        // Two parts that wrap as wholes, as on the area pages: joined by a "·", a phone broke
        // the line after the dot, or inside the date.
        ?>
        <p class="text-label mt-1 flex flex-wrap gap-x-3 text-muted">
            <span><?php echo esc_html(sprintf('Bestellung Nr. %s', $order->get_order_number())); ?><?php if ($created !== null) : ?> <span class="whitespace-nowrap"><?php echo esc_html(sprintf('vom %s', wc_format_datetime($created))); ?></span><?php endif; ?></span>
            <span class="whitespace-nowrap"><?php echo esc_html(wc_get_order_status_name($order->get_status())); ?></span>
        </p>

        <?php if ($drawings !== '') : ?>
            <ul class="mt-5 flex flex-wrap gap-2"><?php echo $drawings; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- drawings of the plugin ?></ul>
        <?php endif; ?>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
            <p><span class="text-muted">Gesamt</span> <strong class="font-semibold"><?php echo wp_kses_post($order->get_formatted_order_total()); ?></strong></p>
            <?php echo stiqon_button('Bestellung ansehen', ['variant' => 'secondary', 'href' => $order->get_view_order_url(), 'class' => 'no-underline']); ?>
        </div>
    </section>
    <?php
});
