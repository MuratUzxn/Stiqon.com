<?php
/**
 * Quantity and the button of a product with variations, under the sum of the
 * choice – the way Canva's print dialogue ends: "Summe", the price, one wide
 * button. On a phone the bar stays at the bottom of the screen while the
 * options are in view (see variable.php).
 *
 * The sum repeats the price of the choice above the options; the page's
 * script keeps it in step with the choice.
 *
 * @version 10.5.2
 */

defined('ABSPATH') || exit;

global $product;

$priced = stiqon_product_choice($product)['variation'] ?? $product;
?>
<div class="woocommerce-variation-add-to-cart variations_button max-lg:contents">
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

    <div class="z-20 bg-paper max-lg:sticky max-lg:bottom-0 max-lg:-mx-[clamp(1.25rem,4vw,2rem)] max-lg:px-[clamp(1.25rem,4vw,2rem)] max-lg:pt-3 max-lg:pb-[max(0.75rem,env(safe-area-inset-bottom))] max-lg:shadow-[0_-1px_0_var(--color-line)] lg:mt-2" data-buy-bar>
        <div class="flex items-baseline justify-between gap-4">
            <span class="font-semibold">Summe</span>
            <span class="text-heading tabular-nums" data-total><?php echo $priced->get_price() !== '' ? wp_kses_post(wc_price((float) wc_get_price_to_display($priced))) : ''; ?></span>
        </div>
        <p class="text-label text-right text-muted">inkl. MwSt. zzgl. Versandkosten</p>

        <button type="submit" class="single_add_to_cart_button button alt text-action mt-3 inline-flex h-12 w-full items-center justify-center rounded-full bg-ink px-6 text-paper transition-colors duration-200 ease-soft hover:bg-ink-soft"><?php echo esc_html($product->single_add_to_cart_text()); ?></button>
    </div>

    <?php do_action('woocommerce_after_add_to_cart_button'); ?>

    <input type="hidden" name="add-to-cart" value="<?php echo absint($product->get_id()); ?>">
    <input type="hidden" name="product_id" value="<?php echo absint($product->get_id()); ?>">
    <input type="hidden" name="variation_id" class="variation_id" value="0">
</div>
