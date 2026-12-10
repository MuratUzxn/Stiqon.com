<?php
/**
 * What the theme tells search engines about a page, beyond what WordPress and
 * WooCommerce print themselves.
 *
 * An SEO plugin (Yoast SEO, Rank Math and the like) prints the same and lets
 * the owner word it. While one is active, the theme leaves the page's head to
 * it, so no page carries two descriptions. What keeps pages out of search
 * engines – cart, account, search results, the announcement – stays in place
 * either way.
 */

defined('ABSPATH') || exit;

/**
 * Whether an SEO plugin prints the page's description and the like in place of
 * the theme. Asked while the page is drawn: by then every plugin is loaded.
 */
function stiqon_seo_plugin_active(): bool
{
    $active = defined('WPSEO_VERSION') // Yoast SEO
        || defined('RANK_MATH_VERSION') // Rank Math
        || defined('SEOPRESS_VERSION') // SEOPress
        || defined('AIOSEO_VERSION') || function_exists('aioseo') // All in One SEO
        || defined('THE_SEO_FRAMEWORK_VERSION'); // The SEO Framework

    /**
     * Whether an SEO plugin takes care of the page's description, its link
     * preview and its structured data – for one the theme does not know by name.
     *
     * @param bool $active Whether one of the plugins the theme knows is active.
     */
    return (bool) apply_filters('stiqon_seo_plugin_active', $active);
}

/**
 * Whether search engines may take the page being drawn into their index, as the
 * robots tag WordPress prints says (filter "wp_robots"): not while the site asks
 * them to stay away (Einstellungen › Lesen), and not on search results, cart,
 * checkout, account, the withdrawal form or the announcement.
 */
function stiqon_page_is_indexable(): bool
{
    $robots = apply_filters('wp_robots', []);

    return ! is_array($robots) || empty($robots['noindex']);
}

/**
 * The page's description for search results, in words the shop already shows:
 * the home page's sentence, the excerpt of a page or product (a product's short
 * description), else the lead of an area. Null where there is none: search
 * engines then pick a passage of the page, as they do without the tag.
 */
function stiqon_meta_description(): ?string
{
    if (is_front_page()) {
        return 'Werbemittel mit Ihrem Motiv – Sticker, Flyer, Visitenkarten, Plakate, Kalender, Textilien und mehr: Bild wählen, Vorschau auf jedem Produkt ansehen.';
    }

    $post = is_singular() ? get_queried_object() : null;

    // Behind a password, the page does not show its excerpt either.
    if (! $post instanceof WP_Post || post_password_required($post)) {
        return null;
    }

    $excerpt = wp_strip_all_tags(strip_shortcodes($post->post_excerpt), true);

    if ($excerpt !== '') {
        return $excerpt;
    }

    return stiqon_current_area()['lead'] ?? null;
}

/**
 * What a link to the page shows where it is shared – in a messenger, on a
 * social network: its title, description and picture (Open Graph, which X
 * reads as well). Only for the home page and single pages; empty elsewhere.
 *
 * @return array<string, string> Property => content.
 */
function stiqon_link_preview(): array
{
    $post = is_singular() ? get_queried_object() : null;

    // The home page by the name it has in the browser's tab – also where it is a page of the
    // site (Einstellungen › Lesen): front-page.php draws it all the same.
    if (is_front_page()) {
        $title = wp_get_document_title();
        $url = home_url('/');
    } elseif ($post instanceof WP_Post) {
        $title = single_post_title('', false);
        $url = wp_get_canonical_url($post);
    } else {
        return [];
    }

    // The language and country of the site's language: "de_DE" also for the formal "de_DE_formal".
    $locale = preg_match('/^[a-z]{2,3}_[A-Z]{2}/', get_locale(), $match) === 1 ? $match[0] : '';
    $image = stiqon_share_image();

    return array_filter([
        'og:site_name' => get_bloginfo('name'),
        'og:type' => 'website',
        'og:locale' => $locale,
        'og:title' => (string) $title,
        'og:url' => is_string($url) ? $url : '',
        'og:description' => (string) stiqon_meta_description(),
        'og:image' => $image['url'],
        'og:image:width' => (string) $image['width'],
        'og:image:height' => (string) $image['height'],
        'og:image:alt' => $image['alt'],
    ], static fn (string $content): bool => $content !== '');
}

/**
 * The picture a link to the page is shown with: the page's own (its featured
 * image – a product photo, once there is one), the photo of its area, the site
 * icon, the theme's icon. With its size, and a text for those who do not see it.
 * Behind a password, the page's own picture stays hidden, as the page does.
 *
 * @return array{url: string, width: int, height: int, alt: string}
 */
function stiqon_share_image(): array
{
    $post = is_singular() ? get_queried_object() : null;

    if ($post instanceof WP_Post && ! post_password_required($post) && has_post_thumbnail($post)) {
        $id = (int) get_post_thumbnail_id($post);
        $image = wp_get_attachment_image_src($id, 'large');

        if (is_array($image)) {
            $alt = trim((string) get_post_meta($id, '_wp_attachment_image_alt', true));

            return ['url' => $image[0], 'width' => (int) $image[1], 'height' => (int) $image[2], 'alt' => $alt !== '' ? $alt : get_the_title($post)];
        }
    }

    // An area page shows its photo; a product the one of its area.
    $area = stiqon_current_area();

    if ($area === null && $post instanceof WP_Post && $post->post_type === 'product' && function_exists('wc_get_product')) {
        $product = wc_get_product($post);
        $slug = $product instanceof WC_Product ? (stiqon_product_area($product)['slug'] ?? null) : null;
        $area = $slug !== null ? (stiqon_area_definitions()[$slug] ?? null) : null;
    }

    $photo = $area['photo'] ?? null;

    if (is_array($photo)) {
        $file = "assets/brand/sortiment/{$photo['file']}.webp";
        $size = is_file(get_theme_file_path($file)) ? wp_getimagesize(get_theme_file_path($file)) : false;

        if (is_array($size)) {
            return ['url' => get_theme_file_uri($file), 'width' => (int) $size[0], 'height' => (int) $size[1], 'alt' => $photo['alt']];
        }
    }

    if (has_site_icon()) {
        return ['url' => get_site_icon_url(512), 'width' => 512, 'height' => 512, 'alt' => get_bloginfo('name')];
    }

    return ['url' => get_theme_file_uri('assets/brand/icon-512.png'), 'width' => 512, 'height' => 512, 'alt' => get_bloginfo('name')];
}

/**
 * Who runs the shop and what the site is called, for search engines: the name
 * they show with its results, and the logo beside it (structured data, on the
 * home page). The address stays out: whether the shop's address is the one of
 * the imprint is the owner's to say.
 *
 * @return array<string, mixed>
 */
function stiqon_site_data(): array
{
    $home = home_url('/');
    $name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);

    return [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'OnlineStore',
                '@id' => $home.'#organization',
                'name' => $name,
                'url' => $home,
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => has_site_icon() ? get_site_icon_url(512) : get_theme_file_uri('assets/brand/icon-512.png'),
                    'width' => 512,
                    'height' => 512,
                ],
            ],
            [
                '@type' => 'WebSite',
                '@id' => $home.'#website',
                'name' => $name,
                'url' => $home,
                'inLanguage' => get_bloginfo('language'),
                'publisher' => ['@id' => $home.'#organization'],
            ],
        ],
    ];
}

/**
 * The path a product page shows (Start › Sticker), for search engines, which
 * show it with the result in place of the address. Handed to WooCommerce: it
 * prints it together with the product's own structured data.
 */
function stiqon_product_breadcrumb_data(): void
{
    global $product;

    if (! $product instanceof WC_Product || ! is_product() || $product->get_id() !== get_queried_object_id()
        || ! class_exists('WC_Breadcrumb') || ! WC()->structured_data instanceof WC_Structured_Data || stiqon_seo_plugin_active()) {
        return;
    }

    $path = new WC_Breadcrumb();
    $path->add_crumb('Start', home_url('/'));
    $area = stiqon_product_area($product);

    if ($area !== null) {
        $path->add_crumb($area['label'], $area['url']);
    }

    $path->add_crumb($product->get_name(), (string) get_permalink($product->get_id()));

    WC()->structured_data->generate_breadcrumblist_data($path);
}

add_action('woocommerce_single_product_summary', 'stiqon_product_breadcrumb_data', 5);

/**
 * WordPress answers for every page and product under /page/2/ and beyond as
 * well, with the same content – an area page even calls itself "Seite 2" then.
 * Those addresses lead back to the page itself, so it is found under one.
 * (Nothing on a single page is divided into numbered pages: an account's lists
 * and the comments count by other means.)
 */
add_action('template_redirect', static function (): void {
    if (is_singular() && ! is_preview() && (int) get_query_var('paged') > 1) {
        $address = get_permalink(get_queried_object());

        if (is_string($address)) {
            wp_safe_redirect($address, 301);
            exit;
        }
    }
});

/**
 * WordPress' sitemap lists every published page and product, but not every one
 * is a page to be found: the shop page leads to the home page (inc/shop.php);
 * cart, checkout, account and the form for withdrawing from a contract ask
 * search engines to stay away; the sample sheet is for whoever looks after the
 * site's appearance. Nor is anything behind a password, or a product hidden
 * from catalogue and search alike ("Sichtbarkeit: Versteckt"). Listed, each
 * costs search engines a visit that finds nothing to take in.
 */
add_filter('wp_sitemaps_posts_query_args', static function (mixed $args, mixed $type): mixed {
    if (! is_array($args)) {
        return $args;
    }

    $args['has_password'] = false;

    if ($type === 'page') {
        $hidden = function_exists('wc_get_page_id') ? array_map('wc_get_page_id', ['shop', 'cart', 'checkout', 'myaccount']) : [];
        $hidden[] = function_exists('eu_owb_get_withdrawal_page_id') ? (int) eu_owb_get_withdrawal_page_id() : 0;
        $hidden[] = stiqon_page('musterbogen')?->ID ?? 0;

        $args['post__not_in'] = array_values(array_unique(array_filter(
            array_map('intval', [...(array) ($args['post__not_in'] ?? []), ...$hidden]),
            static fn (int $id): bool => $id > 0,
        )));
    }

    if ($type === 'product' && function_exists('wc_get_product_visibility_term_ids')) {
        $terms = wc_get_product_visibility_term_ids();

        // Hidden is both at once: left out of only one of the two, a product can still be found.
        $listed = [
            'relation' => 'OR',
            ['taxonomy' => 'product_visibility', 'field' => 'term_taxonomy_id', 'terms' => [(int) ($terms['exclude-from-catalog'] ?? 0)], 'operator' => 'NOT IN'],
            ['taxonomy' => 'product_visibility', 'field' => 'term_taxonomy_id', 'terms' => [(int) ($terms['exclude-from-search'] ?? 0)], 'operator' => 'NOT IN'],
        ];

        $args['tax_query'] = empty($args['tax_query']) ? [$listed] : ['relation' => 'AND', $args['tax_query'], $listed];
    }

    return $args;
}, 10, 2);

/**
 * Nor are WooCommerce's lists of a category, tag or other property of products:
 * the theme leads them to the area pages and the home page (inc/shop.php).
 */
add_filter('wp_sitemaps_taxonomies', static function (mixed $taxonomies): mixed {
    return is_array($taxonomies) ? array_diff_key($taxonomies, array_flip(get_object_taxonomies('product'))) : $taxonomies;
});

/**
 * What the theme adds to the page's head for search engines, and for the sites
 * a link to it is shared on.
 */
function stiqon_head_meta(): void
{
    if (stiqon_seo_plugin_active()) {
        return;
    }

    // WordPress names the canonical address of single pages and products itself, but not that
    // of a home page that lists, as this one does: under ?orderby=… or with a newsletter's
    // tracking parameters, it would count as a page of its own.
    if (is_front_page() && ! is_singular() && ! is_paged()) {
        printf('<link rel="canonical" href="%s">'."\n", esc_url(home_url('/')));
    }

    if (! stiqon_page_is_indexable()) {
        return;
    }

    $description = stiqon_meta_description();

    if ($description !== null) {
        printf('<meta name="description" content="%s">'."\n", esc_attr($description));
    }

    $preview = stiqon_link_preview();

    foreach ($preview as $property => $content) {
        printf('<meta property="%s" content="%s">'."\n", esc_attr($property), in_array($property, ['og:url', 'og:image'], true) ? esc_url($content) : esc_attr($content));
    }

    // The small card: the pictures at hand are square or small.
    if ($preview !== []) {
        echo '<meta name="twitter:card" content="summary">'."\n";
    }

    if (is_front_page() && ! is_paged()) {
        printf('<script type="application/ld+json">%s</script>'."\n", wp_json_encode(stiqon_site_data(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP));
    }
}

add_action('wp_head', 'stiqon_head_meta', 2);
