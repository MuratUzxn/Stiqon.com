<?php

namespace Stiqon\Shop\Search;

use Stiqon\Shop\Catalog\Areas;
use Stiqon\Shop\Catalog\Choice;
use Stiqon\Shop\Catalog\Gallery;
use Stiqon\Shop\Catalog\ProductView;
use Stiqon\Shop\Mockup\Kinds;
use Stiqon\Shop\Performance\Products;
use Stiqon\Shop\Plugin;
use WC_Product;
use WC_Product_Attribute;
use WP_Post;
use WP_Term;
use WP_REST_Request;
use WP_REST_Response;

/**
 * What the shop's search looks through: one entry per area (a category of
 * products), per product and per variant a visitor can see – "Runde Sticker"
 * on each material.
 *
 * The results page asks find(). The page's script fetches the same entries
 * from the address route() sets up and ranks them in the browser, so results
 * appear while a visitor types.
 *
 * The entries are gathered once and kept for everyone. So they hold what
 * everyone may see – no product behind a password – and prices as a visitor
 * without an account sees them, whoever's request happens to gather them.
 */
final class Index
{
    public const REST_NAMESPACE = 'stiqon/v1';

    public const REST_ROUTE = '/suchindex';

    /** What these kinds of products are called besides their names (see Mockup\Kinds). */
    private const ALSO_CALLED = [
        'sticker' => 'Aufkleber Klebeetiketten Etiketten Labels',
        'flyer' => 'Flugblatt Flugblätter Handzettel Werbezettel Prospekt',
        'card' => 'Karten Kärtchen Geschäftskarten Grußkarten Einladungskarten Einladungen',
        'calendar' => 'Kalender Planer Jahresplaner Monatskalender',
        'folder' => 'Mappe Mappen Angebotsmappe Präsentationsmappe',
        'leaflet' => 'Faltblatt Faltblätter Falzflyer Prospekt Folder',
        'envelope' => 'Briefumschlag Briefumschläge Kuvert Couvert Umschlag',
        'letter' => 'Briefbogen Briefpapier Geschäftspapier Geschäftsausstattung',
        'notepad' => 'Block Blöcke Notizblock Schreibblock Notizen',
        'brochure' => 'Heft Hefte Katalog Kataloge Prospekt Magazin',
        'standee' => 'Aufsteller Kundenstopper Plakatständer Werbetechnik',
        'poster' => 'Poster Plakat Plakate Aushang',
        'rollup' => 'Rollup Roll-up Banner Messe Display Werbetechnik',
        'banner' => 'Banner Plane Planen Werbebanner Werbetechnik',
        'box' => 'Karton Kartons Versandkarton Schachtel Verpackung Verpackungen',
        'bag' => 'Tüte Tüten Tragetasche Papiertüte Verpackung',
        'tote' => 'Stofftasche Baumwolltasche Jutebeutel Beutel Tasche',
        'shirt' => 'T-Shirt Shirt Shirts Textil Textilien Kleidung Hoodie',
        'mug' => 'Tasse Tassen Becher Kaffeebecher Werbeartikel',
        'bottle' => 'Flasche Flaschen Trinkflasche Werbeartikel',
        'coaster' => 'Bierdeckel Untersetzer Werbeartikel',
    ];

    /** The fields of an entry the page's script gets. The others are for the results page. */
    private const PUBLISHED = ['n', 's', 'u', 'p', 'g', 'c', 't', 'k', 'w', 'm'];

    /** Raised when an entry gains or changes a field, so lists gathered before are not served. */
    private const FORMAT = 3;

    private const CACHE = 'stiqon_search_index';

    /** A change that none of the hooks below reports shows after this long at the latest. */
    private const CACHE_SECONDS = 3600;

    private const CHANGES = [
        // A product or one of its variations was saved.
        'woocommerce_delete_product_transients',
        // Names of categories and options.
        'created_term', 'edited_term', 'delete_term',
        // Addresses: pages a theme sends areas to, and how addresses are built.
        'save_post_page', 'update_option_permalink_structure', 'update_option_woocommerce_permalinks', 'switch_theme',
        // A new version of a theme or plugin may gather the entries differently.
        'upgrader_process_complete',
    ];

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'route']);

        foreach (self::CHANGES as $hook) {
            add_action($hook, [self::class, 'forget'], 10, 0);
        }

        // WooCommerce reports none of these: a product goes to the bin or comes
        // back, a scheduled one goes live, one is deleted for good.
        add_action('transition_post_status', [self::class, 'forgetMoved'], 10, 3);
        add_action('deleted_post', [self::class, 'forgetDeleted'], 10, 2);
    }

    /**
     * All entries, areas first, then each product followed by its variants –
     * by that order Matcher knows which product a variant belongs to.
     *
     * Besides what Entry::searchable() says is compared, an entry holds what a
     * result shows – "n" name, "s" line below it, "u" address, "p" price as
     * text, "g" which small shape stands for it, "c" the tint of its area – and,
     * for products and variants, what a card on the results page is drawn from.
     *
     * @return list<array<string, mixed>>
     */
    public static function entries(): array
    {
        if (! function_exists('wc_get_products')) {
            return [];
        }

        // Addresses are part of the entries: a shop that moved must not serve the old ones.
        $signature = md5(home_url('/').'|'.Plugin::VERSION.'|'.self::FORMAT.'|'.get_locale());
        $cached = get_transient(self::CACHE);

        if (is_array($cached) && ($cached['signature'] ?? null) === $signature && is_array($cached['entries'] ?? null)) {
            return $cached['entries'];
        }

        $entries = self::build();

        set_transient(self::CACHE, ['signature' => $signature, 'entries' => $entries], self::CACHE_SECONDS);

        return $entries;
    }

    public static function forget(): void
    {
        delete_transient(self::CACHE);
    }

    /**
     * @param  mixed  $new  the status a post got
     * @param  mixed  $old  the status it had
     * @param  mixed  $post  the post
     */
    public static function forgetMoved($new, $old, $post): void
    {
        if ($new !== $old && self::listed($post)) {
            self::forget();
        }
    }

    /**
     * @param  mixed  $id  number of the deleted post
     * @param  mixed  $post  the post as it was
     */
    public static function forgetDeleted($id, $post = null): void
    {
        if (self::listed($post)) {
            self::forget();
        }
    }

    private static function listed(mixed $post): bool
    {
        return $post instanceof WP_Post && in_array($post->post_type, ['product', 'product_variation'], true);
    }

    /**
     * What a query finds, best first: areas, and cards in the form the gallery
     * hands them to the theme (see Catalog\Gallery).
     *
     * @return array{query: string, total: int, areas: list<array{name: string, note: string, url: string}>, cards: list<array<string, mixed>>}
     */
    public static function find(string $query, int $limit): array
    {
        $entries = self::concealed() ? [] : self::entries();
        $hits = Matcher::rank($entries, $query);
        $found = ['query' => $query, 'total' => count($hits), 'areas' => [], 'cards' => []];
        $ids = [];

        // The products among the results, read together instead of one after the other – with
        // the options of their variations, which their cards are drawn with.
        foreach (array_slice($hits, 0, max(0, $limit)) as $position) {
            if ($entries[$position]['kind'] !== 'area') {
                $ids[] = (int) $entries[$position]['id'];
            }
        }

        Products::load($ids);

        foreach (array_slice($hits, 0, max(0, $limit)) as $position) {
            $entry = $entries[$position];

            if ($entry['kind'] === 'area') {
                $found['areas'][] = ['name' => $entry['n'], 'note' => $entry['s'], 'url' => $entry['u']];

                continue;
            }

            $product = wc_get_product($entry['id']);

            // Gone, taken back or locked since the entries were gathered.
            if (! $product instanceof WC_Product || $product->get_status() !== 'publish' || $product->get_post_password() !== '') {
                $found['total']--;

                continue;
            }

            $found['cards'][] = [
                'key' => $entry['slug'].($entry['option'] !== null ? '--'.$entry['option'] : ''),
                'product' => $product,
                'slug' => $entry['slug'],
                'title' => $entry['n'],
                'summary' => $entry['summary'],
                'option' => $entry['option'],
                // A card names the option it is drawn with; a product's area goes without saying.
                'subtitle' => $entry['kind'] === 'variant' ? $entry['s'] : null,
                'chosen' => $entry['chosen'],
                'url' => $entry['u'],
                'price' => $entry['price'],
            ];
        }

        return $found;
    }

    public static function route(): void
    {
        register_rest_route(self::REST_NAMESPACE, self::REST_ROUTE, [
            'methods' => 'GET',
            'callback' => [self::class, 'respond'],
            // Nothing in it that the shop's pages do not show to everyone.
            'permission_callback' => '__return_true',
        ]);
    }

    public static function respond(WP_REST_Request $request): WP_REST_Response
    {
        // Before the shop opens the answer depends on who asks, so nobody may keep it for the next one.
        if (get_option('woocommerce_coming_soon') === 'yes') {
            $response = new WP_REST_Response(['entries' => self::concealed() ? [] : self::published()]);
            $response->header('Cache-Control', 'no-store');

            return $response;
        }

        $body = ['entries' => self::published()];
        $tag = '"'.md5((string) wp_json_encode($body)).'"';

        // A browser that has the entries asks whether they changed. A server that
        // compresses responses may have handed the tag on marked as weak ("W/").
        $known = array_map(
            static fn (string $sent): string => (string) preg_replace('~^W/~', '', trim($sent)),
            explode(',', (string) $request->get_header('if_none_match')),
        );
        $unchanged = in_array($tag, $known, true);

        $response = new WP_REST_Response($unchanged ? null : $body, $unchanged ? 304 : 200);
        $response->header('ETag', $tag);
        $response->header('Cache-Control', 'public, max-age=300');

        return $response;
    }

    /**
     * The entries as the page's script gets them.
     *
     * @return list<array<string, mixed>>
     */
    private static function published(): array
    {
        $published = array_flip(self::PUBLISHED);

        return array_map(
            static fn (array $entry): array => array_filter(array_intersect_key($entry, $published), static fn (mixed $value): bool => $value !== ''),
            self::entries(),
        );
    }

    /**
     * Before a shop opens, WooCommerce shows visitors a "coming soon" page in
     * place of the shop's pages. Search must not tell them more than those
     * pages do. Whoever WooCommerce lets see the shop – its managers, and
     * visitors who were given the private link – can search it too.
     */
    public static function concealed(): bool
    {
        if (get_option('woocommerce_coming_soon') !== 'yes' || current_user_can('manage_woocommerce')) {
            return false;
        }

        /** This filter is documented in WooCommerce: src/Internal/ComingSoon/ComingSoonRequestHandler.php */
        if (apply_filters('woocommerce_coming_soon_exclude', false)) {
            return false;
        }

        $key = (string) get_option('woocommerce_share_key');
        $shown = isset($_COOKIE['woo-share']) && is_string($_COOKIE['woo-share']) ? wp_unslash($_COOKIE['woo-share']) : '';

        return ! (get_option('woocommerce_private_link') === 'yes' && $key !== '' && hash_equals($key, $shown));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function build(): array
    {
        // WooCommerce works out the price to show for the customer of the current
        // request: where they live, whether they pay VAT. These entries are kept
        // for everyone, so they are gathered as for a visitor nothing is known of.
        $customer = WC()->customer;
        WC()->customer = null;

        try {
            return self::gather();
        } finally {
            WC()->customer = $customer;
        }
    }

    /**
     * The area a product is listed under – named below its name, and the field
     * of colour of its row – among the areas it belongs to. The first by
     * default, which is the first by name; a theme that names one area per
     * product on its own pages (a path, a card's tint) names the same here, so
     * that a product in two areas does not lie on another tint in search.
     *
     * @param  list<WP_Term>  $belongs
     */
    private static function area(array $belongs, WC_Product $product): ?WP_Term
    {
        /**
         * Which of its areas a product is listed under in search.
         *
         * @param  WP_Term|null  $area  the first of them, null for none
         * @param  list<WP_Term>  $belongs  all areas of the product
         * @param  WC_Product  $product
         */
        $chosen = apply_filters('stiqon_shop_product_area', $belongs[0] ?? null, $belongs, $product);

        foreach ($belongs as $term) {
            // Only one of its own areas: anything else keeps the first.
            if ($chosen instanceof WP_Term && $term->term_id === $chosen->term_id) {
                return $term;
            }
        }

        return $belongs[0] ?? null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function gather(): array
    {
        // The ids first: the products are then read together, not one after the other.
        $products = Products::load(array_map('intval', (array) wc_get_products([
            'status' => 'publish',
            'visibility' => 'search',
            // WordPress keeps posts behind a password out of its search, too.
            'has_password' => false,
            'limit' => -1,
            // Equals by their ids, as before: the database hands over the ids of equals in no order of its own.
            'orderby' => ['menu_order' => 'ASC', 'ID' => 'ASC'],
            'return' => 'ids',
        ])));

        $areas = [];
        $entries = [];

        /**
         * The field of colour a theme lays an area's products on, by its name
         * among Mockup\Stage::TONES ("butter"); empty for none.
         *
         * @param  string  $tone  empty
         * @param  WP_Term  $term  the area's product category
         */
        $tone = static fn (?WP_Term $term): string => $term instanceof WP_Term ? (string) apply_filters('stiqon_shop_area_tone', '', $term) : '';

        foreach ($products as $product) {
            $view = ProductView::resolve($product);
            $type = $view['type'] ?? '';
            $form = $type !== '' && Kinds::has($type) ? ($view['spec'][Kinds::of($type)::form()['key']] ?? null) : null;
            $visible = ProductView::visible($product);
            $cards = Gallery::cards($product, $visible);
            $prices = array_filter(array_column($cards, 'price'), 'is_float');

            // The area's page shows the product in each area it belongs to; a result names one of them.
            $belongs = Areas::of($product);
            $area = self::area($belongs, $product);
            $keywords = self::keywords([self::ALSO_CALLED[$type] ?? '', $area?->name, $cards[0]['summary']], self::offered($product), $visible);

            foreach ($belongs as $term) {
                $areas[$term->term_id] ??= ['term' => $term, 'types' => [], 'products' => 0];
                $areas[$term->term_id]['types'][$type] = true;
                $areas[$term->term_id]['products']++;
            }

            $shared = [
                'g' => $type.(is_string($form) ? '-'.$form : ''),
                'c' => $tone($area),
                'id' => $product->get_id(),
                'slug' => $product->get_slug(),
                'summary' => $cards[0]['summary'],
            ];

            $entries[] = self::entry('product', $product->get_name(), $area?->name ?? '', $keywords['product'], $shared + [
                'u' => $product->get_permalink(),
                'price' => $prices === [] ? null : min($prices),
                'option' => null,
                'chosen' => [],
            ]);

            if ($visible === null) {
                continue;
            }

            foreach ($cards as $card) {
                $entries[] = self::entry('variant', $card['title'], (string) $card['subtitle'], $keywords['variant'], $shared + [
                    'u' => $card['url'],
                    'price' => $card['price'],
                    'option' => $card['option'],
                    'chosen' => $card['chosen'],
                ]);
            }
        }

        $first = [];

        foreach ($areas as $area) {
            $url = Areas::url($area['term']);

            if ($url === null) {
                continue;
            }

            $types = array_values(array_filter(array_keys($area['types']), 'strlen'));

            $first[] = self::entry(
                'area',
                $area['term']->name,
                $area['products'] === 1 ? '1 Produkt' : $area['products'].' Produkte',
                implode(' ', array_map(static fn (string $type): string => self::ALSO_CALLED[$type] ?? '', $types)),
                // An area of several kinds of product shows the shape of its first.
                ['u' => $url, 'price' => null, 'g' => $types[0] ?? '', 'c' => $tone($area['term'])],
            );
        }

        return array_merge($first, $entries);
    }

    /**
     * What a product and each of its variants are found by besides their
     * names: what else the product is called, its area, the sentence about it,
     * and the name of every value it is sold in – so that "t-shirt xl" and
     * "tassen 36" find it, not only the option its cards show. A variant is
     * found by the label of its own option ("Material"), but not by that
     * option's other values: those are variants of their own, and "holografische
     * folie" does not ask for the transparent one.
     *
     * @param  list<?string>  $about  what else it is called, its area, the sentence about it
     * @param  array<string, list<string>>  $options  option => names of the values it is sold in (see offered())
     * @param  array{key: string, label: string}|null  $visible  the option its cards show (see ProductView::visible())
     * @return array{product: string, variant: string}
     */
    public static function keywords(array $about, array $options, ?array $visible = null): array
    {
        $about = implode(' ', array_filter($about));
        $besides = array_diff_key($options, [$visible['key'] ?? '' => true]);

        return [
            'product' => trim($about.' '.implode(' ', array_merge(...array_values($options)))),
            'variant' => trim(($visible['label'] ?? '').' '.$about.' '.implode(' ', array_merge(...array_values($besides)))),
        ];
    }

    /**
     * The names of the values a product can be bought in, per option and in
     * the order of the product page: "pa_textilgroesse" => ["S", "M", "L"].
     *
     * @return array<string, list<string>>
     */
    private static function offered(WC_Product $product): array
    {
        $attributes = $product->get_attributes();
        $names = [];

        foreach (Choice::offered($product) as $key => $values) {
            $attribute = $attributes[$key] ?? null;

            // The values of an attribute are the slugs of its terms; those of an option typed in on the product, its texts.
            $names[$key] = $attribute instanceof WC_Product_Attribute && $attribute->is_taxonomy()
                ? array_column(array_filter(ProductView::options($product, $attribute), static fn (array $option): bool => in_array($option['slug'], $values, true)), 'name')
                : $values;
        }

        return $names;
    }

    /**
     * @param  array<string, mixed>  $more  address, price and whatever else the entry carries
     * @return array<string, mixed>
     */
    private static function entry(string $kind, string $name, string $subtitle, string $keywords, array $more): array
    {
        return [
            'kind' => $kind,
            'n' => $name,
            's' => $subtitle,
            // wc_price() returns markup; a result shows the price as text.
            'p' => isset($more['price']) ? 'ab '.html_entity_decode(wp_strip_all_tags(wc_price($more['price'])), ENT_QUOTES, 'UTF-8') : '',
        ] + $more + Entry::searchable($kind, $name, $subtitle, $keywords);
    }
}
