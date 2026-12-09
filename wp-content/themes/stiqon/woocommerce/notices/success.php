<?php
/**
 * Messages from WooCommerce ("… wurde Ihrem Warenkorb hinzugefügt"), one card
 * each: the sentence, and after it the button that belongs to it.
 *
 * On a product page the message reports what was just done there: a dark card
 * with a check, like the bar that reports a motif. Everywhere else (cart,
 * checkout, account) it is the grey card.
 *
 * @version 8.6.0
 */

defined('ABSPATH') || exit;

if (! $notices) {
    return;
}

$on_product = function_exists('is_product') && is_product();
?>
<?php foreach ($notices as $notice) : ?>
    <div class="<?php echo esc_attr(stiqon_classes(['woocommerce-message shop-notice', 'on-night relative bg-night text-on-night' => $on_product])); ?>"<?php echo wc_get_notice_data_attr($notice); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> role="alert">
        <?php if ($on_product) : ?>
            <span class="absolute top-5 left-5 inline-flex size-9 items-center justify-center rounded-full bg-sun text-ink" aria-hidden="true"><?php echo stiqon_icon('check'); ?></span>
        <?php endif; ?>
        <?php echo stiqon_notice_content(wc_kses_notice($notice['notice'])); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- passed through wc_kses_notice() ?>
    </div>
<?php endforeach; ?>
