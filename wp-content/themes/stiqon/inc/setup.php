<?php
/**
 * What the theme supports and what it switches off.
 */

defined('ABSPATH') || exit;

add_action('after_setup_theme', function (): void {
    add_theme_support('title-tag');
    add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);

    // The shop pages are rendered by this theme's own templates.
    add_theme_support('woocommerce');
});

// Pages get a field for an excerpt, as posts and products have one: a page's excerpt is its
// description in search results (inc/seo.php).
add_action('init', static function (): void {
    add_post_type_support('page', 'excerpt');
});
