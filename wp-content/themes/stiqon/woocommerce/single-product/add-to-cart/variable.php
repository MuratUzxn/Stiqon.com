<?php
/**
 * The options of a product and the button, for a product with variations.
 * Laid out after Canva's print dialogue (see stiqon_option_style()): the
 * option the drawing shows as cards with a sentence and a small drawing, short
 * lists as two cards side by side, the quantity as rows with their prices,
 * long lists as pills.
 *
 * Whatever it looks like, each option is a group of radio buttons. They are
 * the form's real fields: the form works without script, and the plugin finds
 * the variation for what was chosen. A card's sentence and a row's price
 * describe the radio button; its name stays the value's name.
 *
 * WooCommerce's own script (price of the choice, which combinations exist)
 * reads select elements. One per option is kept for it – never shown, and
 * without a name, so it is not sent with the form. The page's script passes a
 * choice made on the cards on to it.
 *
 * Every value can be chosen. Where a value does not go with the rest of the
 * choice, the page's script moves the rest to a combination that exists and
 * says so below the options.
 *
 * @version 11.1.0
 */

defined('ABSPATH') || exit;

global $product;

$variations_json = wp_json_encode($available_variations);
$variations_attr = function_exists('wc_esc_json') ? wc_esc_json($variations_json) : _wp_specialchars($variations_json, ENT_QUOTES, 'UTF-8', true);
$groups = stiqon_product_option_groups($product, $attributes);
$views = stiqon_product_views($product);
$drawings = array_column($views['views'], 'html', 'value');
$chosen = array_column($groups, 'chosen', 'name');
$prices = stiqon_variation_prices($product);

// The ring of a chosen card and the focus ring of the keyboard, shared by every kind of card.
$card = 'rounded-card bg-mist transition-colors duration-200 ease-soft peer-hover:bg-mist-deep peer-checked:bg-paper peer-checked:ring-2 peer-checked:ring-ink peer-checked:ring-inset peer-focus-visible:outline-2 peer-focus-visible:outline-offset-3 peer-focus-visible:outline-ink';

do_action('woocommerce_before_add_to_cart_form'); ?>

<form class="variations_form cart mt-8 flex flex-col" action="<?php echo esc_url(apply_filters('woocommerce_add_to_cart_form_action', $product->get_permalink())); ?>" method="post" enctype="multipart/form-data" data-product_id="<?php echo absint($product->get_id()); ?>" data-product_variations="<?php echo $variations_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped for an attribute above ?>" data-currency="<?php echo esc_attr(get_woocommerce_currency()); ?>" data-prices="<?php echo esc_attr((string) wp_json_encode($prices)); ?>">
    <?php do_action('woocommerce_before_variations_form'); ?>

    <?php if (empty($available_variations) && false !== $available_variations) : ?>
        <p class="stock out-of-stock rounded-card bg-mist px-5 py-4 text-muted"><?php echo esc_html(apply_filters('woocommerce_out_of_stock_message', __('This product is currently out of stock and unavailable.', 'woocommerce'))); ?></p>
    <?php else : ?>
        <div class="variations grid gap-7">
            <?php foreach ($groups as $group) : ?>
                <?php
                $style = stiqon_option_style($group, $views['key']);
                $costs = $style === 'quantity' ? stiqon_option_prices($prices, $chosen, $group['name'], array_map('strval', array_keys($group['values']))) : [];
                ?>
                <fieldset data-style="<?php echo esc_attr($style); ?>">
                    <legend class="text-label font-semibold"><?php echo esc_html($group['label']); ?></legend>
                    <div class="<?php echo esc_attr(['seen' => 'mt-3 grid gap-2', 'quantity' => 'mt-3 grid gap-2', 'cards' => 'mt-3 grid grid-cols-2 gap-2', 'pills' => 'mt-3 flex flex-wrap gap-2'][$style]); ?>">
                        <?php foreach ($group['values'] as $value => $label) : ?>
                            <?php
                            $value = (string) $value;
                            $id = sanitize_html_class($group['key'].'-'.sanitize_title($value));
                            $description = $group['descriptions'][$value] ?? '';
                            $pieces = stiqon_option_pieces($value);
                            $radio = [
                                'type' => 'radio',
                                'class' => 'peer absolute inset-0 z-10 size-full cursor-pointer opacity-0',
                                'name' => $group['name'],
                                'value' => $value,
                                'data-select' => $group['key'],
                                'data-group' => $group['label'],
                                'data-label' => $label,
                                'checked' => $group['chosen'] === $value,
                                // Cards and rows say more than the value's name; the name is what the radio button is called.
                                'aria-labelledby' => $style === 'pills' ? null : $id.'-name',
                                'aria-describedby' => $style === 'pills' || ($description === '' && $style !== 'quantity') ? null : $id.'-more',
                            ];
                            ?>
                            <label class="relative block">
                                <input<?php echo stiqon_attributes($radio); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper ?>>

                                <?php if ($style === 'seen') : ?>
                                    <span class="<?php echo esc_attr($card); ?> flex min-h-20 items-center gap-4 py-3 pr-3 pl-5 peer-checked:[&_[data-card-drawing]]:bg-mist">
                                        <span class="min-w-0 grow">
                                            <span id="<?php echo esc_attr($id); ?>-name" class="block font-semibold"><?php echo esc_html($label); ?></span>
                                            <?php if ($description !== '') : ?>
                                                <span id="<?php echo esc_attr($id); ?>-more" class="text-label mt-0.5 block text-muted"><?php echo esc_html($description); ?></span>
                                            <?php endif; ?>
                                        </span>
                                        <?php if (isset($drawings[$value])) : ?>
                                            <span class="flex size-16 shrink-0 items-center justify-center rounded-control bg-paper p-1.5" aria-hidden="true" data-card-drawing>
                                                <?php echo $drawings[$value]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- finished markup from the plugin ?>
                                            </span>
                                        <?php endif; ?>
                                    </span>
                                <?php elseif ($style === 'quantity') : ?>
                                    <span class="<?php echo esc_attr($card); ?> flex min-h-14 items-center justify-between gap-4 px-5 py-3">
                                        <span id="<?php echo esc_attr($id); ?>-name" class="font-semibold"><?php echo esc_html($label); ?></span>
                                        <span id="<?php echo esc_attr($id); ?>-more" class="text-right" data-needs-script>
                                            <span class="block font-semibold tabular-nums" data-option-price><?php echo isset($costs[$value]) ? wp_kses_post(wc_price($costs[$value])) : ''; ?></span>
                                            <?php if ($pieces !== null) : ?>
                                                <span class="text-label block text-muted tabular-nums" data-piece-price data-pieces="<?php echo esc_attr((string) $pieces); ?>"><?php echo isset($costs[$value]) ? wp_kses_post(wc_price($costs[$value] / $pieces)).' je Stück' : ''; ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </span>
                                <?php elseif ($style === 'cards') : ?>
                                    <span class="<?php echo esc_attr($card); ?> flex h-full min-h-14 flex-col justify-center px-4 py-3">
                                        <span id="<?php echo esc_attr($id); ?>-name" class="block font-semibold hyphens-auto wrap-break-word"><?php echo esc_html($label); ?></span>
                                        <?php if ($description !== '') : ?>
                                            <span id="<?php echo esc_attr($id); ?>-more" class="text-label mt-0.5 block text-muted"><?php echo esc_html($description); ?></span>
                                        <?php endif; ?>
                                    </span>
                                <?php else : ?>
                                    <?php // At least as wide as it is high: a size such as "S" would otherwise be narrower than a finger. ?>
                                    <span class="text-action inline-flex h-11 min-w-11 items-center justify-center rounded-full bg-ink/8 px-4 transition-colors duration-200 ease-soft peer-checked:bg-ink peer-checked:text-paper peer-hover:bg-ink/14 peer-checked:peer-hover:bg-ink peer-focus-visible:outline-2 peer-focus-visible:outline-offset-3 peer-focus-visible:outline-ink">
                                        <?php echo esc_html($label); ?>
                                    </span>
                                <?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <select id="<?php echo esc_attr($group['key']); ?>" data-attribute_name="<?php echo esc_attr($group['name']); ?>" data-show_option_none="yes" hidden>
                        <option value=""></option>
                        <?php foreach ($group['values'] as $value => $label) : ?>
                            <option value="<?php echo esc_attr($value); ?>" <?php selected($group['chosen'], (string) $value); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </fieldset>
            <?php endforeach; ?>

            <?php // What the script chose along with the visitor's own choice: to read, and – from a region that is there from the start – to hear. ?>
            <p class="text-label -mt-2 text-muted" x-show="note" x-text="note" style="display: none" data-options-note></p>
            <p class="sr-only" role="status" x-text="note"></p>
        </div>

        <div class="reset_variations_alert screen-reader-text" role="alert" aria-live="polite" aria-relevant="all"></div>

        <?php do_action('woocommerce_after_variations_table'); ?>

        <?php // On a phone both wrappers step aside (display: contents): the bar with the button then belongs to the whole form and stays at the bottom of the screen while the options are in view. ?>
        <div class="single_variation_wrap mt-8 max-lg:contents">
            <?php
            do_action('woocommerce_before_single_variation');
            do_action('woocommerce_single_variation');
            do_action('woocommerce_after_single_variation');
            ?>
        </div>
    <?php endif; ?>

    <?php do_action('woocommerce_after_variations_form'); ?>
</form>

<?php
do_action('woocommerce_after_add_to_cart_form');
