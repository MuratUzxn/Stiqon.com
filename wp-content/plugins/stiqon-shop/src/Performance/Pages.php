<?php

namespace Stiqon\Shop\Performance;

/**
 * The pages WooCommerce, Germanized and the footer of every page look at – the
 * shop, the cart, the legal texts – are read before them, with one query.
 * WooCommerce reads a few of them together itself; the others were read one
 * query at a time.
 */
final class Pages
{
    /** The pages as wc_get_page_id() knows them; Germanized adds its legal texts and the withdrawal form. */
    private const NAMES = ['shop', 'cart', 'checkout', 'myaccount', 'terms', 'refund_returns', 'revocation', 'data_security', 'imprint', 'payment_methods', 'shipping_costs', 'withdraw_from_contract'];

    public static function register(): void
    {
        // Before WooCommerce (at 5) and Germanized (at 10) look at them.
        add_action('init', [self::class, 'prime'], 1);
    }

    public static function prime(): void
    {
        if (! function_exists('wc_get_page_id')) {
            return;
        }

        // The pages as the settings name them first, as they are stored: Germanized
        // looks at some of them, one at a time, while it works out which page to use
        // instead of one that is not published – also when it is asked for the setting.
        $stored = array_map(static fn (string $name): int => self::stored("woocommerce_{$name}_page_id"), self::NAMES);
        $stored[] = self::stored('wp_page_for_privacy_policy');

        self::read($stored);

        // Then the pages WooCommerce and Germanized settle on, where those are others.
        $used = array_map('wc_get_page_id', self::NAMES);

        if (function_exists('eu_owb_get_withdrawal_page_id')) {
            $used[] = (int) eu_owb_get_withdrawal_page_id();
        }

        self::read($used);
    }

    /**
     * A page setting as it is stored, without asking the database or the plugins
     * that filter it: the settings were read as the plugin was loaded (Options).
     * Only which pages to read depends on it, not which page anyone uses.
     */
    private static function stored(string $option): int
    {
        $value = wp_load_alloptions()[$option] ?? wp_cache_get($option, 'options');

        return is_scalar($value) ? (int) $value : 0;
    }

    /**
     * Only the pages: what is filed with them is read where it is needed, as
     * before. Pages already read are not read again.
     *
     * @param  list<mixed>  $ids
     */
    private static function read(array $ids): void
    {
        _prime_post_caches(array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0))), false, false);
    }
}
