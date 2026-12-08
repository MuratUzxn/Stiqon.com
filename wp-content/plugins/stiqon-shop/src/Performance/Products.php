<?php

namespace Stiqon\Shop\Performance;

use WC_Data;
use WC_Product;
use WC_Product_Variable;
use WP_Post;
use WP_Query;

/**
 * Products read together. WooCommerce reads what belongs to a product – its
 * meta data a second time, in a copy of its own; for a product with
 * variations the prices and variations it noted down – each time it loads one,
 * with queries of their own. An area page with a dozen products asked the
 * database some thirty times more than it needs to, a product page with its
 * variations two dozen times.
 *
 * Read ahead, the same rows land where WooCommerce looks for them first, and
 * it reads nothing again: what it then makes of them is what it made before.
 */
final class Products
{
    /**
     * What WooCommerce notes down for a product with variations, under the
     * product's id – the names it reads ahead itself as it loads one
     * (WC_Product_Variable_Data_Store_CPT::read_product_data()). All of them,
     * even those a list does not use: of any left out, it would ask again.
     */
    private const TRANSIENTS = ['wc_var_prices_', 'wc_product_children_', 'wc_child_has_weight_', 'wc_child_has_dimensions_', 'wc_related_'];

    /**
     * How many products one query reads at most: a catalogue of thousands stays
     * within what a host lets one query be.
     */
    private const CHUNK = 500;

    public static function register(): void
    {
        // Before WooCommerce writes the product's variations into the page (at 30).
        add_action('woocommerce_variable_add_to_cart', [self::class, 'variations'], 0);
        add_filter('the_posts', [self::class, 'listed'], 10, 2);
    }

    /**
     * The products a page of the administration's list shows, read together
     * before it shows them a row at a time. Takes whatever the filter is handed:
     * a plugin may apply it in its own way.
     */
    public static function listed(mixed $posts, mixed $query = null): mixed
    {
        if (is_array($posts) && $posts !== [] && $query instanceof WP_Query && is_admin() && $query->is_main_query() && $query->get('post_type') === 'product') {
            self::prime(array_map(static fn (mixed $post): int => $post instanceof WP_Post ? $post->ID : (int) $post, $posts));
        }

        return $posts;
    }

    /**
     * The products with these ids, in this order, and the options of their
     * variations, which a card or a choice reads next.
     *
     * @param  list<int>  $ids
     * @return list<WC_Product>
     */
    public static function load(array $ids): array
    {
        self::prime($ids);

        $products = array_values(array_filter(array_map('wc_get_product', $ids), static fn (mixed $product): bool => $product instanceof WC_Product));
        $children = [];

        foreach ($products as $product) {
            if ($product instanceof WC_Product_Variable) {
                array_push($children, ...array_map('intval', $product->get_visible_children()));
            }
        }

        // One query for all of them instead of one per product.
        foreach (array_chunk($children, self::CHUNK) as $chunk) {
            update_meta_cache('post', $chunk);
        }

        return $products;
    }

    /**
     * What WooCommerce reads when it loads these products, read ahead.
     *
     * @param  list<int>  $ids
     */
    public static function prime(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            // The posts themselves, their terms and their meta data, as WooCommerce has WordPress read them.
            _prime_post_caches($chunk, true, true);

            // With an object cache that outlives the request, transients are kept there, not among the settings.
            if (! wp_using_ext_object_cache()) {
                $names = [];

                foreach ($chunk as $id) {
                    foreach (self::TRANSIENTS as $transient) {
                        array_push($names, "_transient_{$transient}{$id}", "_transient_timeout_{$transient}{$id}");
                    }
                }

                wp_prime_option_caches($names);
            }

            self::meta($chunk);
        }
    }

    /**
     * WooCommerce's copy of the products' meta data: it keeps the rows with
     * their ids, which WordPress's own cache does not, and reads them with a
     * query per product. They are read here as it reads them – the rows of a
     * product in the order they were written – and kept where it looks for them
     * (WC_Data::generate_meta_cache_key()); it leaves out what it keeps
     * elsewhere when it takes them, as it does after its own query.
     *
     * The keys are worked out before the rows are read, as WooCommerce does:
     * should another request save one of the products in between, what was read
     * before lands under a key that is no longer asked for – with an object
     * cache that outlives the request, it would otherwise be kept as valid.
     *
     * @param  list<int>  $ids
     */
    public static function meta(array $ids): void
    {
        global $wpdb;

        $keys = [];

        foreach ($ids as $id) {
            $keys[(int) $id] = WC_Data::generate_meta_cache_key((int) $id, 'products');
        }

        $cached = $keys === [] ? [] : wp_cache_get_multiple(array_values($keys), 'products');
        $missing = array_keys(array_filter($keys, static fn (string $key): bool => ! is_array($cached[$key] ?? null)));

        foreach (array_chunk($missing, self::CHUNK) as $chunk) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the ids are integers
            $rows = $wpdb->get_results("SELECT post_id, meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN (".implode(',', $chunk).') ORDER BY meta_id');
            $meta = array_fill_keys(array_map(static fn (int $id): string => $keys[$id], $chunk), []);

            foreach ((array) $rows as $row) {
                $meta[$keys[(int) $row->post_id]][] = (object) ['meta_id' => $row->meta_id, 'meta_key' => $row->meta_key, 'meta_value' => $row->meta_value];
            }

            wp_cache_set_multiple($meta, 'products');
        }
    }

    /**
     * The variations of the page's product, before WooCommerce writes them into
     * the page: it loads each, and each would read its meta data by itself. Not
     * where WooCommerce leaves them to be asked for when chosen – with more
     * variations than its threshold – as it loads none then.
     */
    public static function variations(): void
    {
        $product = $GLOBALS['product'] ?? null;

        if (! $product instanceof WC_Product_Variable) {
            return;
        }

        $children = array_map('intval', $product->get_children());

        // The same question WooCommerce asks (woocommerce_variable_add_to_cart()).
        if (count($children) <= apply_filters('woocommerce_ajax_variation_threshold', 30, $product)) {
            self::meta($children);
        }
    }
}
