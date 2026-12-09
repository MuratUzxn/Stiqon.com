<?php
/**
 * The unit tests cover the plugin's own logic and run without WordPress.
 * The few WordPress functions the templates use are stood in for here.
 */

define('ABSPATH', dirname(__DIR__, 2).'/');

if (! function_exists('esc_attr')) {
    function esc_attr($text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (! function_exists('esc_html')) {
    function esc_html($text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (! function_exists('wp_get_environment_type')) {
    /**
     * "local" unless a test says otherwise: mistakes stop the page while
     * developing. Tests set the global to see how a live shop behaves.
     */
    function wp_get_environment_type(): string
    {
        return $GLOBALS['stiqon_test_environment'] ?? 'local';
    }
}

/*
 * What Performance\Options asks WordPress before it reads settings ahead: a
 * page of an ordinary single site unless a test sets one of the globals. The
 * names it hands on are kept in $GLOBALS['stiqon_test_primed'], one list per
 * call.
 */
if (! function_exists('is_admin')) {
    function is_admin(): bool
    {
        return $GLOBALS['stiqon_test_admin'] ?? false;
    }
}

if (! function_exists('wp_installing')) {
    function wp_installing(): bool
    {
        return $GLOBALS['stiqon_test_installing'] ?? false;
    }
}

if (! function_exists('is_multisite')) {
    function is_multisite(): bool
    {
        return $GLOBALS['stiqon_test_multisite'] ?? false;
    }
}

if (! function_exists('wp_using_ext_object_cache')) {
    function wp_using_ext_object_cache(): bool
    {
        return $GLOBALS['stiqon_test_object_cache'] ?? false;
    }
}

if (! function_exists('wp_prime_option_caches')) {
    function wp_prime_option_caches(array $options): void
    {
        $GLOBALS['stiqon_test_primed'][] = $options;
    }
}

require dirname(__DIR__, 2).'/wp-content/plugins/stiqon-shop/src/autoload.php';
require dirname(__DIR__, 2).'/wp-content/plugins/stiqon-shop/src/helpers.php';
