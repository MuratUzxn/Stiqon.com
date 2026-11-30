<?php
/**
 * Quantity and the button of a product with variations.
 *
 * @version 10.5.2
 */

defined('ABSPATH') || exit;

global $product;

// What the current choice costs – the same price the page shows under the title (price.php).
$priced = stiqon_product_choice($product)['variation'] ?? $product;
$amount = $priced->get_price() === '' ? '' : wc_price((float) wc_get_price_to_display($priced));
// Said only where it is so: a shop may show its prices without VAT (WooCommerce › Einstellungen › Mehrwertsteuer).
$with_vat = wc_tax_enabled() && get_option('woocommerce_tax_display_shop') === 'incl';
?>
<div class="woocommerce-variation-add-to-cart variations_button flex flex-wrap items-center gap-3">
    <?php
    // The price once more, where the choice is made final. On a phone the price under the
    // title has left the screen by the time the last option is chosen, and a tap on
    // "250 Stück" changed a number nobody saw. The page's script keeps this one in step
    // with it (product.js); without script both are the price of the choice the page was
    // opened with.
    ?>
    <?php if ($amount !== '') : ?>
        <p class="flex w-full items-baseline justify-between gap-4">
            <span class="text-label text-muted"><?php echo esc_html($with_vat ? 'Preis Ihrer Auswahl (inkl. MwSt.)' : 'Preis Ihrer Auswahl'); ?></span>
            <span class="text-heading whitespace-nowrap" data-choice-price><?php echo $amount; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- price markup from WooCommerce ?></span>
        </p>
    <?php endif; ?>

    <?php do_action('woocommerce_before_add_to_cart_button'); ?>

    <?php
    do_action('woocommerce_before_add_to_cart_quantity');

    woocommerce_quantity_input([
        'min_value' => $product->get_min_purchase_quantity(),
        'max_value' => $product->get_max_purchase_quantity(),
        'input_value' => isset($_POST['quantity']) ? wc_stock_amount(wp_unslash($_POST['quantity'])) : $product->get_min_purchase_quantity(), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- repopulates the field; wc_stock_amount() normalises it
    ]);

    do_action('woocommerce_after_add_to_cart_quantity');
    ?>

    <?php // Across the column, like the buttons that lead on from the cart and the checkout: the one thing this side of the page is for. ?>
    <button type="submit" class="single_add_to_cart_button button alt text-action inline-flex h-12 grow items-center justify-center rounded-full bg-ink px-6 text-paper transition-colors duration-200 ease-soft hover:bg-ink-soft"><?php echo esc_html($product->single_add_to_cart_text()); ?></button>

    <?php do_action('woocommerce_after_add_to_cart_button'); ?>

    <input type="hidden" name="add-to-cart" value="<?php echo absint($product->get_id()); ?>">
    <input type="hidden" name="product_id" value="<?php echo absint($product->get_id()); ?>">
    <input type="hidden" name="variation_id" class="variation_id" value="0">
</div>
