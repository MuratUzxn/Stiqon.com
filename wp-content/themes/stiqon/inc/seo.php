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
 * What the theme adds to the page's head for search engines.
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
}

add_action('wp_head', 'stiqon_head_meta', 2);
