<?php

namespace Stiqon\Shop\Catalog;

use Stiqon\Shop\Performance\Products;
use Stiqon\Shop\Plugin;
use WC_Product;
use WP_Term;
use WP_Term_Query;

/**
 * The cards of an area of the shop: one per product and per option that can be
 * seen – a sticker's material, a flyer's paper. "Runde Sticker" on four
 * materials are four cards, each opening the product with that material chosen.
 *
 * This class gathers the data; the theme draws the cards.
 */
final class Gallery
{
    /**
     * @return array{
     *     products: list<array{slug: string, name: string}>,
     *     axis: array{key: string, parameter: string, label: string, options: list<array{slug: string, name: string}>}|null,
     *     cards: list<array{key: string, product: WC_Product, slug: string, title: string, summary: string, option: ?string, subtitle: ?string, chosen: array<string, string>, url: string, price: ?float}>,
     *     examples: bool
     * }
     */
    public static function of(string $category): array
    {
        $products = self::products($category);

        $gallery = ['products' => [], 'axis' => null, 'cards' => [], 'examples' => false];
        $axes = [];

        foreach ($products as $product) {
            // Stand-ins from tools/dev/example-catalogue.php; the page says so.
            $gallery['examples'] = $gallery['examples'] || (bool) $product->get_meta('_stiqon_example');

            $visible = ProductView::visible($product);

            $gallery['products'][] = ['slug' => $product->get_slug(), 'name' => $product->get_name()];

            array_push($gallery['cards'], ...self::cards($product, $visible));

            if ($visible !== null) {
                $key = $visible['key'];
                $axes[$key] ??= ['key' => $key, 'parameter' => self::parameter($key), 'label' => $visible['label'], 'options' => []];

                foreach ($visible['options'] as $option) {
                    $axes[$key]['options'][$option['slug']] = ['slug' => $option['slug'], 'name' => $option['name']];
                }
            }
        }

        // Options can only be offered as one filter when every product varies in the same way.
        if (count($axes) === 1) {
            $axis = array_values($axes)[0];
            $axis['options'] = array_values($axis['options']);

            $gallery['axis'] = $axis;
        }

        return $gallery;
    }

    /**
     * How many products the area's page lists: the same products as of(), counted
     * without loading them – for the home page's tiles of all areas at once.
     */
    public static function count(string $category): int
    {
        // As a category's slug is looked up in a product query (WP_Tax_Query).
        return self::counts()[sanitize_title($category)] ?? 0;
    }

    /**
     * How many products the page of each category lists, for all categories at
     * once: the products an area's page may list, read with one query, and their
     * categories with another – instead of a product query per area, which the
     * home page asked twelve times (some fifty queries). A product counts under
     * each of its categories and every category above them, as an area's page
     * lists what is filed under a sub-category of its category, too; those above
     * cost a query per level, if any (above()).
     *
     * Kept until a post or a term changes – a product's status, password,
     * catalogue visibility and categories are one or the other, and WordPress
     * moves its markers for both – within the request, and across requests where
     * the shop has an object cache. Products that are sold out count, as the
     * area's page lists them.
     *
     * @return array<string, int>  slug of the category => number of products
     */
    private static function counts(): array
    {
        if (! function_exists('wc_get_products')) {
            return [];
        }

        // With the plugin's version: an update may count differently.
        $key = 'gallery-counts:'.md5(implode('|', [
            wp_cache_get_last_changed('posts'),
            wp_cache_get_last_changed('terms'),
            Plugin::VERSION,
        ]));
        $counts = wp_cache_get($key, 'stiqon_shop');

        if (is_array($counts)) {
            return $counts;
        }

        $ids = array_map('intval', self::products(null, ['return' => 'ids']));
        // Asked of WP_Term_Query itself, not through get_terms(): there, on the front end,
        // WooCommerce also works out its own counts of the categories found (its "get_terms"
        // filter), which go unused here and cost a query per category while it has none at hand.
        $terms = $ids === [] ? [] : (new WP_Term_Query())->query(['taxonomy' => 'product_cat', 'object_ids' => $ids, 'fields' => 'all_with_object_id', 'update_term_meta_cache' => false]);
        $terms = is_array($terms) ? array_values(array_filter($terms, static fn (mixed $term): bool => $term instanceof WP_Term)) : [];
        self::above($terms);
        $filed = [];

        foreach ($terms as $term) {
            foreach ([$term->term_id, ...get_ancestors($term->term_id, 'product_cat', 'taxonomy')] as $id) {
                $category = get_term((int) $id, 'product_cat');

                if ($category instanceof WP_Term) {
                    $filed[(int) $term->object_id][] = $category->slug;
                }
            }
        }

        $counts = self::tally($filed);
        wp_cache_set($key, $counts, 'stiqon_shop');

        return $counts;
    }

    /**
     * Reads the categories above the given ones, a level at a time with one
     * query, for get_ancestors(), which reads each it has not met yet with a
     * query of its own: products filed only under sub-categories cost a query
     * per area otherwise.
     *
     * @param  list<WP_Term>  $terms
     */
    private static function above(array $terms): void
    {
        $met = [];

        foreach ($terms as $term) {
            $met[$term->term_id] = true;
        }

        while ($terms !== []) {
            $parents = [];

            foreach ($terms as $term) {
                if ($term->parent > 0 && ! isset($met[$term->parent])) {
                    $met[$term->parent] = true;
                    $parents[] = $term->parent;
                }
            }

            if ($parents === []) {
                return;
            }

            _prime_term_caches($parents, false);
            $terms = array_values(array_filter(array_map(static fn (int $id): mixed => get_term($id, 'product_cat'), $parents), static fn (mixed $term): bool => $term instanceof WP_Term));
        }
    }

    /**
     * How many products are filed under each category – each product once per
     * category, however often it is filed there.
     *
     * @param  array<int, list<string>>  $filed  id of a product => slugs of the categories it is filed under
     * @return array<string, int>  slug of the category => number of products
     */
    public static function tally(array $filed): array
    {
        $counts = [];

        foreach ($filed as $slugs) {
            foreach (array_unique($slugs) as $slug) {
                $counts[$slug] = ($counts[$slug] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * The first cards of other products of the same area, for "more of these"
     * beside a product. Only as many products are read as cards are wanted.
     *
     * @return list<array{key: string, product: WC_Product, slug: string, title: string, summary: string, option: ?string, subtitle: ?string, chosen: array<string, string>, url: string, price: ?float}>
     */
    public static function beside(WC_Product $product, string $category, int $limit = 4): array
    {
        $cards = [];

        foreach (self::products($category, ['limit' => max(1, $limit), 'exclude' => [$product->get_id()]]) as $other) {
            $cards[] = self::cards($other, ProductView::visible($other))[0];
        }

        return $cards;
    }

    /**
     * The products of an area, in the shop's order: published, listed in the
     * catalogue, and open to everyone – a product behind a password is for
     * whoever was given its address.
     *
     * @param  ?string  $category  slug of the area's category; null for the products of every area
     * @param  array<string, mixed>  $more  further arguments for wc_get_products()
     * @return list<WC_Product|int>  products, or their ids where $more asks for them
     */
    private static function products(?string $category, array $more = []): array
    {
        // Without WooCommerce – an update that failed, a plugin switched off – there is nothing to show.
        if (! function_exists('wc_get_products')) {
            return [];
        }

        // The ids first: the products are then read together, not one after the other.
        $ids = wc_get_products(['return' => 'ids'] + $more + ($category === null ? [] : ['category' => [$category]]) + [
            'status' => 'publish',
            'visibility' => 'catalog',
            'has_password' => false,
            'limit' => -1,
            // Products at the same place in the order by their ids, as the shop has always shown
            // them: asked for ids alone, the database hands over equals in no order of its own.
            'orderby' => ['menu_order' => 'ASC', 'ID' => 'ASC'],
        ]);
        $ids = is_array($ids) ? array_map('intval', array_values($ids)) : [];

        return ($more['return'] ?? null) === 'ids' ? $ids : Products::load($ids);
    }

    /**
     * The cards of one product: one for each value of the option that can be
     * seen, or a single card for a product that always looks the same.
     *
     * @param  array{key: string, label: string, options: list<array{slug: string, name: string}>}|null  $visible  what ProductView::visible() says about the product
     * @return list<array{key: string, product: WC_Product, slug: string, title: string, summary: string, option: ?string, subtitle: ?string, chosen: array<string, string>, url: string, price: ?float}>
     */
    public static function cards(WC_Product $product, ?array $visible): array
    {
        $prices = self::lowestPrices($product, $visible['key'] ?? null);
        $slug = $product->get_slug();

        $card = [
            'key' => $slug,
            'product' => $product,
            'slug' => $slug,
            'title' => $product->get_name(),
            'summary' => trim(wp_strip_all_tags($product->get_short_description())),
            'option' => null,
            'subtitle' => null,
            'chosen' => [],
            'url' => $product->get_permalink(),
            'price' => $prices[''] ?? null,
        ];

        if ($visible === null) {
            return [$card];
        }

        $cards = [];

        foreach ($visible['options'] as $option) {
            $cards[] = [
                'key' => $slug.'--'.$option['slug'],
                'option' => $option['slug'],
                'subtitle' => $option['name'],
                'chosen' => ['attribute_'.$visible['key'] => $option['slug']],
                'url' => add_query_arg('attribute_'.$visible['key'], rawurlencode($option['slug']), $card['url']),
                'price' => $prices[$option['slug']] ?? $card['price'],
            ] + $card;
        }

        return $cards;
    }

    /**
     * Which of the gallery's filters a request asks for. Anything that is not
     * one of the gallery's own products or options is ignored.
     *
     * @param  array<string, mixed>  $query  the request's parameters
     * @return array{produkt: ?string, option: ?string}
     */
    public static function selection(array $gallery, array $query): array
    {
        $pick = static function (mixed $value, array $known): ?string {
            return is_string($value) && in_array($value, array_column($known, 'slug'), true) ? $value : null;
        };

        return [
            'produkt' => $pick($query['produkt'] ?? null, $gallery['products']),
            'option' => $gallery['axis'] === null ? null : $pick($query[self::parameter($gallery['axis']['key'])] ?? null, $gallery['axis']['options']),
        ];
    }

    /**
     * Name of the request parameter for an attribute: "pa_material" is asked for as "material".
     */
    public static function parameter(string $key): string
    {
        return preg_replace('/^pa_/', '', $key) ?? $key;
    }

    /**
     * The lowest price per option of the axis, as the shop displays prices. The
     * key '' holds the lowest price of variations that are not tied to one option
     * (and the price of a product without variations).
     *
     * @return array<string, float>
     */
    private static function lowestPrices(WC_Product $product, ?string $axis): array
    {
        if (! $product->is_type('variable')) {
            $price = $product->get_price();

            return $price === '' ? [] : ['' => (float) wc_get_price_to_display($product)];
        }

        $prices = $product->get_variation_prices(true)['price'] ?? [];
        $lowest = [];

        // One query for the attributes of all variations instead of one each.
        update_meta_cache('post', array_keys($prices));

        foreach ($prices as $variation => $price) {
            $option = $axis === null ? '' : (string) get_post_meta((int) $variation, 'attribute_'.$axis, true);

            $lowest[$option] = min($lowest[$option] ?? INF, (float) $price);
        }

        return $lowest;
    }
}
