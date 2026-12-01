<?php
/**
 * How the theme presents WooCommerce's pages.
 *
 * The product page keeps WooCommerce's template and hook structure: the files
 * under woocommerce/ replace single templates, and the functions here take the
 * places of single hooked functions. Everything else stays where WooCommerce
 * puts it, so extensions (Germanized, a supplier's plugin, payment buttons)
 * find the hooks they expect.
 */

defined('ABSPATH') || exit;

/**
 * On product pages the theme styles everything itself; WooCommerce's
 * stylesheets would fight it rule by rule. The same goes for cart, checkout
 * and account, see stiqon_declare_shop_page().
 */
add_filter('woocommerce_enqueue_styles', static fn ($styles) => function_exists('is_product') && is_product() ? [] : $styles);

/**
 * Whether the page being shown is one WooCommerce draws inside a page of the
 * site: cart, checkout (with the order confirmation), account – and the page
 * with Germanized's form for withdrawing from a contract, which is built from
 * the same form markup.
 */
function stiqon_is_woocommerce_page(): bool
{
    if (! function_exists('is_cart')) {
        return false;
    }

    return is_cart() || is_checkout() || is_account_page() || stiqon_is_withdrawal_page();
}

/**
 * Whether the page being shown is the one with Germanized's form for
 * withdrawing from a contract.
 */
function stiqon_is_withdrawal_page(): bool
{
    return function_exists('eu_owb_get_withdrawal_page_id') && is_page() && get_queried_object_id() === (int) eu_owb_get_withdrawal_page_id();
}

/**
 * Opened with the link from an order's e-mail, Germanized's withdrawal form
 * fills in that customer's name and e-mail address. Like WooCommerce's own
 * pages for one customer, the page is kept out of caches and search engines.
 */
add_action('template_redirect', static function (): void {
    if (stiqon_is_withdrawal_page()) {
        nocache_headers();
    }
});

add_filter('wp_robots', static function (mixed $robots): mixed {
    return is_array($robots) && stiqon_is_withdrawal_page() ? wp_robots_no_robots($robots) : $robots;
});

/**
 * Whether a page written in the editor holds something WooCommerce or
 * Germanized draws – one of their shortcodes or blocks. Such a page needs
 * what they load; a page of plain text does not (stiqon_declare_written_page()).
 */
function stiqon_page_holds_shop_content(): bool
{
    return stiqon_content_holds_shop_content((string) get_post_field('post_content', get_queried_object_id()));
}

/**
 * The test behind it, for a piece of editor content. Shortcodes are asked of
 * WordPress instead of being recognised by name: every registered one whose
 * function belongs to WooCommerce or Germanized counts – [sale_products] as
 * much as [woocommerce_cart]. A synced pattern counts as well: what it holds
 * is kept elsewhere, so the page may need it.
 */
function stiqon_content_holds_shop_content(string $content): bool
{
    if (preg_match('~<!-- wp:(?:(?:woocommerce|woocommerce-germanized|vendidero)[/-]|block\s)~', $content)) {
        return true;
    }

    if (! str_contains($content, '[')) {
        return false;
    }

    foreach ($GLOBALS['shortcode_tags'] ?? [] as $tag => $callback) {
        if (has_shortcode($content, (string) $tag) && stiqon_is_shop_plugin_callback($callback)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a callback is defined in WooCommerce or in Germanized.
 */
function stiqon_is_shop_plugin_callback(mixed $callback): bool
{
    if (is_string($callback) && str_contains($callback, '::')) {
        $callback = explode('::', $callback, 2);
    }

    try {
        $reflection = match (true) {
            is_array($callback) && count($callback) === 2 && (is_object($callback[0]) || is_string($callback[0])) && is_string($callback[1]) => new ReflectionMethod($callback[0], $callback[1]),
            is_string($callback), $callback instanceof Closure => new ReflectionFunction($callback),
            is_object($callback) && method_exists($callback, '__invoke') => new ReflectionMethod($callback, '__invoke'),
            default => null,
        };
    } catch (ReflectionException) {
        return false;
    }

    $file = $reflection?->getFileName();

    return is_string($file) && (bool) preg_match('~/plugins/woocommerce(?:-germanized)?/~', wp_normalize_path($file));
}

/**
 * The inside of a message from WooCommerce, laid out as the shop shows it: the
 * sentence – as one piece, however many links and bold words it holds – and
 * beside it the button that belongs to it ("Warenkorb anzeigen"), which
 * WooCommerce prints behind its sentence, or in front of it.
 */
function stiqon_notice_content(string $html): string
{
    $button = '<a\b[^>]*\bclass="[^"]*\bbutton\b[^"]*"[^>]*>(?:(?!</a>).)*</a>';
    $action = '';

    if (preg_match('~^\s*('.$button.')(.*)$~s', $html, $parts)) {
        [, $action, $html] = $parts;
    } elseif (preg_match('~^(.*?)('.$button.')\s*$~s', $html, $parts)) {
        [, $html, $action] = $parts;
    }

    // The sentence keeps room of its own: where there is not about 14rem beside
    // the button, the button moves below it.
    return '<span class="min-w-0 grow basis-56">'.trim($html).'</span>'.$action;
}

/**
 * "×" as the way to take something out of the cart is small and says little.
 * The link keeps everything WooCommerce's script looks for and gets a word.
 */
add_filter('woocommerce_cart_item_remove_link', static function (mixed $link): mixed {
    return is_string($link) ? str_replace('>&times;</a>', '>Entfernen</a>', $link) : $link;
});

/**
 * The row of the sums that names the way of shipping. WooCommerce heads it
 * "Sendung", thinking of an order that leaves in several parcels; for the one
 * parcel an order of this shop is, the word customers look for is "Versand".
 */
add_filter('woocommerce_shipping_package_name', static function (mixed $name, mixed $id = 0, mixed $package = [], mixed $parcels = 1): mixed {
    // An order split into several parcels keeps WooCommerce's "Sendung 1", "Sendung 2".
    return (int) $parcels === 1 ? 'Versand' : $name;
}, 10, 4);

/**
 * Below the way of shipping the cart adds that the options "will be updated
 * during checkout" – before an address is known, other countries may cost
 * otherwise. A shop that delivers to one country has nothing to add there.
 * The marker lets the stylesheet take the empty line away. Unless a way of
 * shipping is set for a part of the country only – islands, say, by their
 * postcodes: then the price can still change once the address is known, and
 * WooCommerce's sentence stays.
 */
add_filter('woocommerce_shipping_estimate_html', static function (mixed $html): mixed {
    return count(WC()->countries->get_shipping_countries()) === 1 && ! stiqon_shipping_differs_within_a_country()
        ? '<span class="stiqon-nothing-to-add"></span>'
        : $html;
});

function stiqon_shipping_differs_within_a_country(): bool
{
    foreach (WC_Shipping_Zones::get_zones() as $zone) {
        foreach ((array) ($zone['zone_locations'] ?? []) as $location) {
            if (in_array($location->type ?? '', ['postcode', 'state'], true)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The line at the checkout that opens the field for a voucher. WooCommerce
 * gives its link one text to read ("Klicken Sie hier, um …") and another one
 * for screen readers; whoever uses both – speaking to the computer, for
 * instance – cannot name what they see. One text, which says what the link does.
 */
add_filter('woocommerce_checkout_coupon_message', static function (): string {
    return 'Haben Sie einen Gutschein? <a href="#" role="button" aria-controls="woocommerce-checkout-form-coupon" aria-expanded="false" class="showcoupon">Gutscheincode eingeben</a>';
});

/**
 * The account's menu. Nothing sold here is a download, and the first page is
 * an overview, whatever software calls it.
 */
add_filter('woocommerce_account_menu_items', static function (mixed $items): mixed {
    if (! is_array($items)) {
        return $items;
    }

    unset($items['downloads']);

    if (isset($items['dashboard'])) {
        $items['dashboard'] = 'Übersicht';
    }

    return $items;
});

/**
 * From an empty cart WooCommerce leads "back to the shop" – its list page,
 * which this shop does not have. The way back is the home page with all areas.
 */
add_filter('woocommerce_return_to_shop_redirect', static fn (): string => home_url('/#werbemittel'));
add_filter('woocommerce_return_to_shop_text', static fn (): string => 'Sortiment ansehen');

add_action('init', function (): void {
    // The drawing takes the place of product photos.
    remove_action('woocommerce_before_single_product_summary', 'woocommerce_show_product_sale_flash', 10);
    remove_action('woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20);
    add_action('woocommerce_before_single_product_summary', 'stiqon_product_stage', 20);

    // Beside it: where the product belongs, then WooCommerce's title, price, summary and form.
    add_action('woocommerce_single_product_summary', 'stiqon_product_path', 4);
    add_action('woocommerce_single_product_summary', 'stiqon_product_net_price', 15);
    remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_rating', 10);
    remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40);
    remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_sharing', 50);

    // Under the form, as rows that open: the description and where shipping is explained.
    add_action('woocommerce_single_product_summary', 'stiqon_product_details', 45);

    // Below: the area's other products – instead of tabs, up-sells and related products.
    remove_action('woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10);
    remove_action('woocommerce_after_single_product_summary', 'woocommerce_upsell_display', 15);
    remove_action('woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20);
    add_action('woocommerce_after_single_product_summary', 'stiqon_product_siblings', 20);

    // In the cart WooCommerce lists the "cross-sells" of what is in it: its own cards with
    // product photos, which this shop does not have – above the sums, pushing them down.
    remove_action('woocommerce_cart_collaterals', 'woocommerce_cross_sell_display');
});

/**
 * WooCommerce has list pages of its own: the shop page, one per category, tag
 * and option. The shop's lists are the area pages, so those addresses lead
 * there – a category to its area, everything else to the home page, which
 * shows all areas. A search for products goes to the shop's one search
 * (inc/search.php).
 */
add_action('template_redirect', function (): void {
    if (! function_exists('is_shop') || is_search()) {
        return;
    }

    if (is_product_category()) {
        $category = get_queried_object();
        $slug = $category instanceof WP_Term ? $category->slug : '';

        wp_safe_redirect(isset(stiqon_required_pages()[$slug]) ? stiqon_page_url($slug) : home_url('/'), 301);
        exit;
    }

    if (is_shop() || is_product_taxonomy()) {
        $target = home_url('/');

        // While the shop is announced, WooCommerce can hand out a private link that lets its
        // holder in. The link leads to WooCommerce's shop page, and its key is read on pages
        // of the shop only – which the home page is not. So the key travels on to an area page.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a key WooCommerce compares with its own.
        $key = isset($_GET['woo-share']) && is_string($_GET['woo-share']) ? sanitize_text_field(wp_unslash($_GET['woo-share'])) : '';
        $area = array_key_first(stiqon_required_pages());

        if ($key !== '' && is_string($area)) {
            $target = add_query_arg('woo-share', rawurlencode($key), stiqon_page_url($area));
        }

        wp_safe_redirect($target, 302);
        exit;
    }
});

/**
 * The area a product belongs to: the first of its categories that the theme
 * has an area page for.
 *
 * @return array{slug: string, label: string, url: string}|null
 */
function stiqon_product_area(WC_Product $product): ?array
{
    // The product's categories and everything above them: an area page also
    // shows what is filed under a sub-category of its category.
    $categories = array_map('intval', wc_get_product_cat_ids($product->get_id()));

    foreach (stiqon_required_pages() as $slug => $label) {
        $category = get_term_by('slug', $slug, 'product_cat');

        if ($category instanceof WP_Term && in_array($category->term_id, $categories, true)) {
            return ['slug' => $slug, 'label' => $label, 'url' => stiqon_page_url($slug)];
        }
    }

    return null;
}

/**
 * The product, drawn large. One drawing per value of the option that can be
 * seen (a sticker's material); the one for the current choice is shown, and the
 * page's script switches between them when another is chosen.
 *
 * Laid out after Canva's print dialogue: arrows on the drawing and a row of
 * small drawings below it lead through the values. Both choose the value, the
 * same as its card beside the drawing – which is the control for keyboards and
 * screen readers. The arrows are buttons of their own; the row below repeats
 * the cards for the pointer and is hidden from assistive technology.
 */
function stiqon_product_stage(): void
{
    global $product;

    $views = stiqon_product_views($product);

    if ($views['views'] === []) {
        return;
    }

    $chosen = $views['key'] !== null ? (stiqon_product_choice($product)['chosen'][$views['key']] ?? null) : null;
    $values = array_column($views['views'], 'value');
    $shown = in_array($chosen, $values, true) ? $chosen : $values[0];
    $several = $views['key'] !== null && count($views['views']) > 1;
    $label = $several ? wc_attribute_label(substr($views['key'], strlen('attribute_')), $product) : '';

    echo '<div class="lg:sticky lg:top-8">';
    echo '<div class="relative aspect-square overflow-hidden rounded-tile bg-mist" data-product-stage'.stiqon_attributes(['data-option' => $views['key']]).'>';

    foreach ($views['views'] as $view) {
        echo '<div class="absolute inset-0 flex items-center justify-center p-[9%]"'.stiqon_attributes(['data-view' => $view['value'], 'hidden' => $view['value'] !== $shown]).'>'
            .$view['html'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- finished markup from the plugin
            .'</div>';
    }

    if ($several) {
        foreach ([[-1, 'left-3 sm:left-4', 'Vorherige', 'chevron-left'], [1, 'right-3 sm:right-4', 'Nächste', 'chevron-right']] as [$step, $place, $word, $icon]) {
            echo '<button type="button" class="absolute top-1/2 '.$place.' z-10 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-paper text-ink transition-colors duration-200 ease-soft hover:bg-mist-deep" data-needs-script'
                .stiqon_attributes(['data-step' => (string) $step, 'aria-label' => $word.' Ansicht: '.$label])
                .' @click="step('.$step.')">'
                .stiqon_icon($icon)
                .'</button>';
        }
    }

    echo '</div>';

    if ($several) {
        echo '<div class="mt-3 flex gap-2 overflow-x-auto" aria-hidden="true" data-needs-script data-product-thumbs>';

        foreach (stiqon_product_views($product)['views'] as $view) {
            echo '<button type="button" tabindex="-1" class="relative flex size-16 shrink-0 items-center justify-center rounded-control bg-mist p-2 transition-colors duration-200 ease-soft hover:bg-mist-deep data-current:ring-2 data-current:ring-ink data-current:ring-inset sm:size-20"'
                .stiqon_attributes(['data-thumb' => $view['value'], 'data-current' => $view['value'] === $shown, 'title' => $view['name']])
                .' @click="show($el.dataset.thumb)">'
                .$view['html'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- finished markup from the plugin
                .'</button>';
        }

        echo '</div>';
    }

    echo '<div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2" data-needs-script>'
        .stiqon_motif_button('Eigenes Motiv ansehen', ['variant' => 'secondary']) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        .'<p class="text-label text-muted">Ihr Bild bleibt in Ihrem Browser.</p>'
        .'</div>';
    echo '</div>';
}

/**
 * Where the product belongs: Start › Sticker.
 */
function stiqon_product_path(): void
{
    global $product;

    $area = stiqon_product_area($product);

    echo '<nav aria-label="Pfad" class="text-label text-muted"><ol class="flex flex-wrap items-center gap-1.5">';
    echo '<li><a href="'.esc_url(home_url('/')).'" class="rounded-sm transition-colors hover:text-ink">Start</a></li>';

    if ($area !== null) {
        echo '<li aria-hidden="true">›</li><li><a href="'.esc_url($area['url']).'" class="rounded-sm transition-colors hover:text-ink">'.esc_html($area['label']).'</a></li>';
    }

    echo '</ol></nav>';
}

/**
 * The price without VAT, small, for business customers. Shown where it differs
 * from the price above; the page's script keeps it in step with the choice.
 */
function stiqon_product_net_price(): void
{
    global $product;

    $priced = stiqon_product_choice($product)['variation'] ?? $product;
    $net = stiqon_net_price_text($priced);

    echo '<p class="text-label mt-1 text-muted" data-net-price'.($net === '' ? ' hidden' : '').'>'.wp_kses_post($net).'</p>';

    // Without the page's script nothing follows a change of choice: the prices above
    // are those of the choice the page was opened with. Where the options cost
    // differently, a line says so – shown only then (data-without-script, header.php).
    if (stiqon_price_depends_on_choice($product)) {
        echo '<p class="text-label mt-2 text-muted" data-without-script style="display: none">'.sprintf('Dieser Preis gilt für die angezeigte Auswahl; je nach Optionen kostet das Produkt %s. Nach „In den Warenkorb“ sehen Sie hier den Preis Ihrer Wahl.', wp_kses_post(wp_strip_all_tags($product->get_price_html()))).'</p>';
    }
}

/**
 * "20,92 € netto" – or nothing for a product without a price, or one whose
 * displayed price is the net price already.
 */
/**
 * Whether what a product costs depends on the options chosen: a product with
 * options whose prices differ.
 */
function stiqon_price_depends_on_choice(mixed $product): bool
{
    return $product instanceof WC_Product_Variable && $product->get_variation_price('min', true) !== $product->get_variation_price('max', true);
}

function stiqon_net_price_text(WC_Product $product): string
{
    if ($product->get_price() === '') {
        return '';
    }

    $net = (float) wc_get_price_excluding_tax($product);
    $shown = (float) wc_get_price_to_display($product);

    return abs($shown - $net) < 0.005 ? '' : wc_price($net).' netto';
}

/**
 * Each variation carries its net price text, for the script that follows the choice.
 */
add_filter('woocommerce_available_variation', function (mixed $data, mixed $product, mixed $variation): mixed {
    // Another plugin may drop a variation by handing back false or nothing;
    // WooCommerce then leaves it out, and so does this.
    if (! is_array($data) || $data === [] || ! $variation instanceof WC_Product) {
        return $data;
    }

    $data['stiqon_net_price'] = stiqon_net_price_text($variation);

    return $data;
}, 10, 3);

/**
 * Under the button, rows that open – as in Canva's print dialogue: the
 * description as written in the product editor, open from the start, and
 * where delivery and payment are explained. Plain <details>: they open
 * without script and with the keyboard.
 */
function stiqon_product_details(): void
{
    global $product;

    $rows = [];
    $description = (string) get_the_content();

    if (trim($description) !== '' || $product->get_meta('_stiqon_example')) {
        ob_start();
        echo '<div class="prose text-muted">';
        the_content();
        echo '</div>';

        if ($product->get_meta('_stiqon_example')) {
            echo '<p class="text-label mt-4 text-muted">Beispielprodukt mit Beispielpreisen. Auswahl und Preise kommen später vom Drucklieferanten.</p>';
        }

        $rows[] = ['Beschreibung', (string) ob_get_clean(), true];
    }

    if (stiqon_page_published('versand-und-zahlung')) {
        $rows[] = ['Versand und Zahlung', '<p class="text-muted">Versandkosten, Lieferländer und Zahlarten stehen unter <a href="'.esc_url(stiqon_page_url('versand-und-zahlung')).'" class="text-ink underline underline-offset-2">Versand und Zahlung</a>. Die Lieferzeit steht beim Preis.</p>', false];
    }

    if ($rows === []) {
        return;
    }

    echo '<div class="mt-10 border-y border-line" data-product-details>';

    foreach ($rows as $index => [$title, $body, $open]) {
        echo '<details class="group'.($index > 0 ? ' border-t border-line' : '').'"'.($open ? ' open' : '').'>'
            .'<summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 py-4 font-semibold [&::-webkit-details-marker]:hidden">'
            .'<span>'.esc_html($title).'</span>'
            .stiqon_icon('chevron-down', 'transition-transform duration-200 ease-soft group-open:rotate-180')
            .'</summary>'
            .'<div class="pb-5">'.$body.'</div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the editor's content, filtered by WordPress, and markup built here
            .'</details>';
    }

    echo '</div>';
}

/**
 * The other products of the same area, each on its first material or paper.
 */
function stiqon_product_siblings(): void
{
    global $product;

    $area = stiqon_product_area($product);

    if ($area === null) {
        return;
    }

    $cards = stiqon_products_beside($product, $area['slug'], 4);

    if ($cards === []) {
        return;
    }

    echo '<section class="mt-16 lg:mt-24" aria-labelledby="weitere">';
    echo '<h2 id="weitere" class="text-title">Weitere '.esc_html($area['label']).'</h2>';
    echo '<ul class="mt-8 grid grid-cols-2 gap-x-3 gap-y-8 sm:gap-x-4 md:grid-cols-3 lg:grid-cols-4">';

    foreach ($cards as $card) {
        echo stiqon_product_card($card); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- finished markup
    }

    echo '</ul></section>';
}

/**
 * The options of a product as groups of choices, in the order WooCommerce shows
 * them, with the chosen value of each.
 *
 * @param  array<string, list<string>>  $attributes  as WooCommerce hands them to its variation form
 * @return list<array{key: string, name: string, label: string, chosen: string, values: array<string, string>, descriptions: array<string, string>}>
 */
function stiqon_product_option_groups(WC_Product $product, array $attributes): array
{
    $choice = stiqon_product_choice($product);
    $chosen = $choice['chosen'];
    $groups = [];

    foreach ($attributes as $attribute => $offered) {
        $key = sanitize_title($attribute);
        $name = 'attribute_'.$key;

        // WooCommerce lists every value a variation uses, also of variations that
        // are switched off or have no price. The plugin knows what can be bought.
        if (is_array($choice['offered'] ?? null)) {
            $offered = array_values(array_intersect(array_map('strval', $offered), $choice['offered'][$key] ?? []));
        }

        // value => what is shown for it, in the order set for the attribute.
        $values = [];

        if (taxonomy_exists($attribute)) {
            foreach (wc_get_product_terms($product->get_id(), $attribute, ['fields' => 'all']) as $term) {
                if (in_array($term->slug, $offered, true)) {
                    $values[$term->slug] = $term->name;
                }
            }
        } else {
            foreach ($offered as $text) {
                $values[(string) $text] = (string) $text;
            }
        }

        if ($values === []) {
            continue;
        }

        // Without the plugin: what the request asks for, what the product preselects, the first value.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only compared with the product's own values.
        $wanted = [$chosen[$name] ?? null, isset($_REQUEST[$name]) && is_string($_REQUEST[$name]) ? wp_unslash($_REQUEST[$name]) : null, $product->get_variation_default_attribute($attribute)];
        $selected = (string) array_key_first($values);

        foreach ($wanted as $value) {
            if (is_string($value) && isset($values[$value])) {
                $selected = $value;

                break;
            }
        }

        $descriptions = [];

        if (taxonomy_exists($attribute)) {
            foreach (array_keys($values) as $value) {
                $term = get_term_by('slug', (string) $value, $attribute);
                $text = $term instanceof WP_Term ? trim(wp_strip_all_tags($term->description)) : '';

                if ($text !== '') {
                    $descriptions[(string) $value] = $text;
                }
            }
        }

        $groups[] = ['key' => $key, 'name' => $name, 'label' => wc_attribute_label($attribute, $product), 'chosen' => $selected, 'values' => $values, 'descriptions' => $descriptions];
    }

    return $groups;
}

/**
 * How an option is offered on the product page, after Canva's print dialogue:
 *
 *   seen      the option the drawing shows (a sticker's material): a card per
 *             value with its sentence and a small drawing
 *   quantity  the number of pieces: a row per value with what it costs
 *   cards     up to four values (sizes, papers): two cards side by side
 *   pills     more values than that (colours, textile sizes): pills
 *
 * @param  array{key: string, name: string, values: array<string, string>}  $group
 */
function stiqon_option_style(array $group, ?string $seen): string
{
    if ($seen !== null && $group['name'] === $seen) {
        return 'seen';
    }

    if ($group['key'] === (string) apply_filters('stiqon_quantity_attribute', 'pa_auflage')) {
        return 'quantity';
    }

    return count($group['values']) <= 4 ? 'cards' : 'pills';
}

/**
 * What every combination of a product's options costs, as displayed: a list
 * of [attribute_pa_… => value, price]. An empty value stands for "any".
 *
 * WooCommerce writes its variations into the form only up to a threshold (30)
 * and asks the server for the rest; the rows of the quantity need the prices of
 * all of them. This list is small – the options and a number per variation.
 *
 * @return list<array{0: array<string, string>, 1: float}>
 */
function stiqon_variation_prices(WC_Product $product): array
{
    if (! $product instanceof WC_Product_Variable) {
        return [];
    }

    $prices = [];

    foreach ($product->get_children() as $id) {
        $variation = wc_get_product($id);

        if (! $variation instanceof WC_Product_Variation || ! $variation->is_purchasable() || ! $variation->variation_is_visible() || $variation->get_price() === '') {
            continue;
        }

        $prices[] = [array_map('strval', $variation->get_variation_attributes()), round((float) wc_get_price_to_display($variation), wc_get_price_decimals())];
    }

    return $prices;
}

/**
 * What each value of one option costs together with the rest of the choice:
 * value => price as displayed. A value no combination fits has none.
 *
 * @param  list<array{0: array<string, string>, 1: float}>  $prices  see stiqon_variation_prices()
 * @param  array<string, string>  $chosen  attribute_pa_… => value, the whole choice
 * @param  list<string>  $values
 * @return array<string, float>
 */
function stiqon_option_prices(array $prices, array $chosen, string $name, array $values): array
{
    $found = [];

    foreach ($values as $value) {
        $wanted = [$name => $value] + $chosen;

        foreach ($prices as [$attributes, $price]) {
            foreach ($attributes as $attribute => $set) {
                if ($set !== '' && isset($wanted[$attribute]) && $set !== $wanted[$attribute]) {
                    continue 2;
                }
            }

            $found[$value] = $price;

            break;
        }
    }

    return $found;
}

/**
 * The number of pieces a value of the quantity stands for – "250" for
 * "250 Stück" – or null where its slug is not a plain number.
 */
function stiqon_option_pieces(string $value): ?int
{
    return preg_match('/^[1-9][0-9]*$/', $value) === 1 ? (int) $value : null;
}

/**
 * In the cart, at the checkout and wherever else WooCommerce shows a small
 * picture of what is being bought, the shop shows the drawing of exactly that
 * variant. In the cart WooCommerce makes it a link to the product, which the
 * drawing's own description names; at the checkout it is decoration beside
 * the name.
 */
function stiqon_cart_item_view(mixed $item): string
{
    $product = is_array($item) ? ($item['data'] ?? null) : null;

    // Without the plugin there is nothing to draw with. Its stand-ins (inc/plugin-missing.php)
    // exist once a page is being drawn; WooCommerce answers its own requests – the overview
    // the checkout fetches after loading, for one – before that.
    if (! $product instanceof WC_Product || ! function_exists('stiqon_product_view')) {
        return '';
    }

    // A variation can leave an option open ("beliebig"). What the customer chose
    // for it is in the row of the cart, not in the variation.
    $chosen = is_array($item['variation'] ?? null) ? array_filter($item['variation'], 'is_string') : [];

    return stiqon_product_view($product, $chosen);
}

add_filter('woocommerce_cart_item_thumbnail', static function (mixed $thumbnail, mixed $item): mixed {
    $view = stiqon_cart_item_view($item);

    if ($view === '') {
        return $thumbnail;
    }

    // At the checkout Germanized sets the picture beside the name, and WooCommerce
    // prints both through the filter for editor content – which takes a drawing
    // apart and leaves the lettering of its motif. A marker passes; the drawing
    // itself follows where the number is printed, see below.
    if (is_checkout()) {
        return '<span class="stiqon-drawing-follows"></span>';
    }

    return '<span class="block w-20 rounded-control bg-mist p-2">'.$view.'</span>';
}, 10, 2);

/**
 * The drawing of each row of the order at the checkout. Before Germanized closes
 * the wrapper it puts around name and picture (priority 1), so that the drawing
 * ends up inside it.
 */
add_filter('woocommerce_checkout_cart_item_quantity', static function (mixed $html, mixed $item): mixed {
    $view = stiqon_cart_item_view($item);

    return $view === '' || ! is_string($html) ? $html : $html.'<span class="stiqon-order-drawing" aria-hidden="true">'.$view.'</span>';
}, 0, 2);

/**
 * E-mails carry the shop's logo in their head – unless the owner chose a
 * picture of their own (WooCommerce › Einstellungen › E-Mails). The address is
 * worked out for every mail, so it stays right when the shop moves.
 */
add_filter('option_woocommerce_email_header_image', 'stiqon_email_logo');
add_filter('default_option_woocommerce_email_header_image', 'stiqon_email_logo');

function stiqon_email_logo(mixed $image): mixed
{
    return is_string($image) && $image !== '' ? $image : get_theme_file_uri('assets/brand/logo-mail-320.png');
}

/**
 * WooCommerce puts a small picture of each product into its e-mails. The
 * products of this shop are drawn, not photographed, and a drawing cannot be
 * sent in a mail – what would show is WooCommerce's grey stand-in. The rows
 * do without – in the mails about an order and in Germanized's about a
 * withdrawal, which list their rows through a filter of their own.
 */
function stiqon_email_rows_without_pictures(mixed $args): mixed
{
    if (is_array($args)) {
        $args['show_image'] = false;
    }

    return $args;
}

add_filter('woocommerce_email_order_items_args', 'stiqon_email_rows_without_pictures');
add_filter('eu_owb_woocommerce_email_withdrawal_items_args', 'stiqon_email_rows_without_pictures');
add_filter('woocommerce_email_fulfillment_items_args', 'stiqon_email_rows_without_pictures');

/**
 * Germanized prints the button for withdrawing from a contract after the
 * footer, on shop pages. This theme has it inside the footer, on every page
 * (footer.php), so the second one is taken away.
 */
add_action('wp_loaded', static function (): void {
    remove_action('wp_footer', ['Vendidero\\OrderWithdrawalButton\\Package', 'print_button'], 5);
});

/**
 * WooCommerce's setting not to mark required fields with a star works through
 * an inline stylesheet the theme leaves out; a class on the body carries it.
 */
add_filter('body_class', static function (mixed $classes): mixed {
    if (is_array($classes) && get_option('woocommerce_checkout_highlight_required_fields', 'yes') === 'no') {
        $classes[] = 'stiqon-required-unmarked';
    }

    return $classes;
});

/**
 * Logging in brings back what the customer left in the cart on an earlier
 * visit and adds it to what is in it now – also at the checkout, where the
 * total then grows without a word. When that happens, the customer is told.
 */
add_action('woocommerce_load_cart_from_session', static function (): void {
    if (is_user_logged_in() && WC()->session && get_user_meta(get_current_user_id(), '_woocommerce_load_saved_cart_after_login', true)) {
        $GLOBALS['stiqon_cart_before_login'] = count((array) WC()->session->get('cart', []));
    }
});

add_action('woocommerce_cart_loaded_from_session', static function (mixed $cart): void {
    if (! isset($GLOBALS['stiqon_cart_before_login']) || ! $cart instanceof WC_Cart) {
        return;
    }

    $before = (int) $GLOBALS['stiqon_cart_before_login'];
    unset($GLOBALS['stiqon_cart_before_login']);

    if ($before > 0 && count($cart->get_cart_contents()) > $before) {
        wc_add_notice(sprintf('Aus Ihrem letzten Besuch lagen noch Artikel in Ihrem Warenkorb; sie sind jetzt dazugekommen. Bitte prüfen Sie, was Sie bestellen. <a href="%s" class="button">Warenkorb ansehen</a>', esc_url(wc_get_cart_url())), 'notice');
    }
});

/**
 * A customer who keeps a delivery address of its own in the account gets it
 * at the checkout: the box for it starts ticked. WooCommerce starts it empty
 * and sends the order to the billing address.
 */
add_filter('woocommerce_ship_to_different_address_checked', static function (mixed $checked): mixed {
    $customer = function_exists('WC') ? WC()->customer : null;

    if ($checked || ! is_user_logged_in() || ! $customer instanceof WC_Customer || $customer->get_shipping_address_1() === '') {
        return $checked;
    }

    foreach (['first_name', 'last_name', 'company', 'address_1', 'address_2', 'postcode', 'city', 'country'] as $field) {
        if ((string) $customer->{"get_shipping_{$field}"}() !== (string) $customer->{"get_billing_{$field}"}()) {
            return true;
        }
    }

    return $checked;
});

/**
 * An order paid in advance that still waits for the money shows the bank
 * details in the account, too – not only on the confirmation and in the mail.
 */
add_action('woocommerce_view_order', static function (mixed $id): void {
    $order = wc_get_order($id);

    if (! $order instanceof WC_Order || $order->get_payment_method() !== 'bacs' || ! $order->has_status('on-hold')) {
        return;
    }

    $gateway = WC()->payment_gateways()->payment_gateways()['bacs'] ?? null;

    if ($gateway instanceof WC_Gateway_BACS) {
        $gateway->thankyou_page($order->get_id());
    }
}, 5);

/**
 * Whether WooCommerce keeps the shop from this visitor ("coming soon"), judged
 * as the search judges it. Announced on the pages of the shop only, the theme's
 * own pages then offer neither a cart nor search results that lead nowhere.
 */
function stiqon_shop_is_concealed(): bool
{
    return class_exists(\Stiqon\Shop\Search\Index::class) && \Stiqon\Shop\Search\Index::concealed();
}
