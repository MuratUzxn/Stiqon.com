<?php
/**
 * What every page needs, it asks the database for once – not once per item:
 * on ordinary hosting each query is a round trip of up to a millisecond, and
 * a page that asks a hundred times too often is a tenth of a second slower.
 * And what it is told is the same as before: each check holds the faster way
 * to the way it replaces.
 *
 *   tools/dev/wp.sh eval-file tests/integration/performance.php
 */

use Stiqon\Shop\Catalog\Gallery;
use Stiqon\Shop\Performance\Options;
use Stiqon\Shop\Performance\Pages;
use Stiqon\Shop\Performance\WithdrawalScript;

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

/**
 * The queries a piece of work sends to the database.
 *
 * @return list<string>
 */
$queries = static function (callable $work): array {
    $sent = [];
    $listen = static function (string $query) use (&$sent): string {
        $sent[] = $query;

        return $query;
    };

    add_filter('query', $listen, PHP_INT_MAX);

    try {
        $work();
    } finally {
        remove_filter('query', $listen, PHP_INT_MAX);
    }

    return $sent;
};

/**
 * The settings a piece of work asks for.
 *
 * @return list<string>
 */
$asked = static function (callable $work): array {
    $names = [];
    $note = static function (mixed $pre, string $name) use (&$names): mixed {
        $names[$name] = true;

        return $pre;
    };

    add_filter('pre_option', $note, PHP_INT_MAX, 2);

    try {
        $work();
    } finally {
        remove_filter('pre_option', $note, PHP_INT_MAX);
    }

    return array_keys($names);
};

/**
 * What this process has read of these settings is forgotten, unless it was read
 * with WordPress's own settings, as on every request: then only what the plugin
 * reads ahead as it is loaded is known.
 *
 * @param  list<string>  $names
 */
$forget = static function (array $names): void {
    $loaded = wp_load_alloptions();
    $missing = (array) wp_cache_get('notoptions', 'options');

    foreach ($names as $name) {
        if (! isset($loaded[$name])) {
            wp_cache_delete($name, 'options');
            unset($missing[$name]);
        }
    }

    wp_cache_set('notoptions', $missing, 'options');
};

// --- Settings ---------------------------------------------------------------------------

$none = new stdClass();
$names = Options::names(! wp_using_ext_object_cache());
$before = [];

// The plugin read them ahead as it was loaded: each is known – a value, or that there is none – before anything asks.
$unknown = array_values(array_filter($names, static function (string $name): bool {
    return ! isset(wp_load_alloptions()[$name]) && wp_cache_get($name, 'options') === false && ! isset(((array) wp_cache_get('notoptions', 'options'))[$name]);
}));

$expect($unknown === [], 'The plugin does not read these settings ahead as it is loaded: '.implode(', ', $unknown));

foreach ($names as $name) {
    $before[$name] = get_option($name, $none);
}

$forget($names);

$primed = count($queries(static fn () => Options::prime()));
$after = [];
$alone = $queries(static function () use ($names, $none, &$after): void {
    foreach ($names as $name) {
        $after[$name] = get_option($name, $none);
    }
});
// Compared by what they hold: a setting stored as an object is read as a new object each time, and one
// stored earlier in this process – a transient that had run out – is held as it was given, a number as a number,
// where the database hands back text.
$held = static fn (mixed $value): string => is_scalar($value) ? (string) $value : serialize($value);
$changed = array_values(array_filter($names, static fn (string $name): bool => ($before[$name] === $none) !== ($after[$name] === $none) || $held($before[$name]) !== $held($after[$name])));

$expect($primed === 1, "Reading the settings ahead takes {$primed} queries instead of one.");
$expect($alone === [], 'Read ahead, settings are still read one by one: '.implode(' | ', $alone));
$expect($changed === [], 'Read ahead, these settings are read as something else: '.implode(', ', $changed));

// A setting that did not exist when it was read ahead and is created later in the request is read as it is.
$late = 'woocommerce_gzd_deposit_packaging_type_font_size';

if ($before[$late] === $none) {
    try {
        add_option($late, '13px', '', false);
        $expect(get_option($late, $none) === '13px', "A setting created after the settings were read ahead ({$late}) is not read as created.");
    } finally {
        delete_option($late);
    }

    $expect(get_option($late, $none) === $none, "A setting deleted after the settings were read ahead ({$late}) is still read.");
}

// --- The pages of the shop and of its legal texts ---------------------------------------

/** The pages WooCommerce, Germanized and the footer of every page look at, as they look. */
$looked = static function (): array {
    $ids = array_map('wc_get_page_id', ['shop', 'cart', 'checkout', 'myaccount', 'terms', 'refund_returns', 'revocation', 'data_security', 'imprint', 'payment_methods', 'shipping_costs', 'withdraw_from_contract']);
    $ids[] = (int) get_option('wp_page_for_privacy_policy');

    if (function_exists('eu_owb_get_withdrawal_page_id')) {
        $ids[] = (int) eu_owb_get_withdrawal_page_id();
    }

    foreach ($ids as $id) {
        if ($id > 0) {
            get_post($id);
        }
    }

    return $ids;
};

$expect(has_action('init', [Pages::class, 'prime']) === 1, 'The pages of the shop are no longer read ahead before WooCommerce and Germanized look at them (init, 1).');

$pages = [];
$settings = $asked(static function () use ($looked, &$pages): void {
    $pages = $looked();
});

// As at the start of a request: of the settings the pages are found by, what the plugin reads ahead; no page read yet.
$forget($settings);
Options::prime();

foreach ((array) get_posts(['post_type' => 'page', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids']) as $id) {
    clean_post_cache((int) $id);
}

$ahead = $queries(static fn () => Pages::prime());
$later = $queries(static function () use ($looked, &$then): void {
    $then = $looked();
});

$expect(count($ahead) === 1, 'Reading the pages of the shop ahead takes '.count($ahead).' queries instead of one: '.implode(' | ', $ahead));
$expect($later === [], 'Read ahead, the pages of the shop are still read one by one: '.implode(' | ', $later));
$expect($then === $pages, 'Read ahead, WooCommerce and Germanized settle on other pages: '.wp_json_encode($pages).' before, '.wp_json_encode($then).' after.');

// --- The theme's pages ----------------------------------------------------------------

/** What the theme said about its pages before it looked them up together: get_page_by_path(), one by one. */
$alone = static function (string $slug): array {
    $page = get_page_by_path($slug);
    $published = $page instanceof WP_Post && $page->post_status === 'publish';

    return [$page?->ID, $published, $published ? get_permalink($page) : home_url("/{$slug}/")];
};

$same = static function (string $when) use ($expect, $alone): void {
    foreach (array_keys(stiqon_required_pages()) as $slug) {
        $together = [stiqon_page($slug)?->ID, stiqon_page_published($slug), stiqon_page_url($slug)];

        $expect($together === $alone($slug), "{$when}: for the area {$slug} the theme says ".wp_json_encode($together).', WordPress '.wp_json_encode($alone($slug)).'.');
    }
};

// Whatever earlier work kept is forgotten: the first look is the one each page of the shop makes.
wp_cache_set_posts_last_changed();

$first = count($queries(static fn () => stiqon_areas()));

// The link to the references asks once, too – not part of what is counted here.
stiqon_navigation();

$again = count($queries(static function (): void {
    stiqon_areas();
    stiqon_navigation();

    foreach (array_keys(stiqon_required_pages()) as $slug) {
        stiqon_page_url($slug);
    }
}));

$expect($first === 1, "The navigation asks the database {$first} times for the pages of the areas instead of once.");
$expect($again === 0, "Asked again, the navigation asks the database {$again} more times.");

$same('As set up');

$flyer = get_page_by_path('flyer');
$made = [];

try {
    // A second page under the same name – a draft can share it – and pages of the areas' names further down:
    // none of them is the page under the address.
    $made[] = wp_insert_post(['post_type' => 'page', 'post_status' => 'draft', 'post_name' => 'flyer', 'post_title' => 'Flyer (Entwurf)'], true);
    $made[] = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'sticker', 'post_title' => 'Sticker (Unterseite)', 'post_parent' => $flyer->ID], true);
    $made[] = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'flyer', 'post_title' => 'Flyer (Unterseite)', 'post_parent' => get_page_by_path('sticker')?->ID], true);

    $same('With a draft of the same name and pages of the areas\' names further down');

    // The area's page is withdrawn: the draft does not stand in for it, nor does the page further down.
    wp_update_post(['ID' => $flyer->ID, 'post_status' => 'draft']);
    $same('With the page of the area withdrawn');
    $expect(! stiqon_page_published('flyer'), 'With its page withdrawn, the area "flyer" is still offered.');

    // Pictures under the same name. WordPress gives a picture a name of its own while a page
    // has it, so they are named here as an import or an old database may have left them.
    $pictures = [];

    foreach (['Flyer (Bild)', 'Flyer (zweites Bild)'] as $title) {
        $picture = wp_insert_attachment(['post_title' => $title, 'post_mime_type' => 'image/png', 'post_status' => 'inherit'], false, 0, true);
        $made[] = $picture;

        if (is_int($picture)) {
            $GLOBALS['wpdb']->update($GLOBALS['wpdb']->posts, ['post_name' => 'flyer'], ['ID' => $picture]);
            clean_post_cache($picture);
            $pictures[] = $picture;
        }
    }

    $same('With pictures of the same name beside the withdrawn page');

    // Only the pictures are left under the name, and a page of that name further down: WordPress shows the last picture there.
    wp_delete_post((int) $made[0], true);
    wp_update_post(['ID' => $flyer->ID, 'post_name' => 'flyer-beiseite']);
    $same('With only pictures under the name');
    $expect(count($pictures) === 2 && stiqon_page('flyer')?->ID === end($pictures), 'With only pictures under the name "flyer", the theme does not find the picture WordPress shows there.');
} finally {
    // The extra pages and the picture go first: published again beside a draft of its name, the page would be renamed.
    foreach ($made as $id) {
        if (is_int($id) && get_post($id) instanceof WP_Post) {
            wp_delete_post($id, true);
        }
    }

    wp_update_post(['ID' => $flyer->ID, 'post_name' => 'flyer', 'post_status' => 'publish']);
}

$same('Back as set up');
$expect(stiqon_page_url('flyer') === get_permalink($flyer->ID), 'With its page back, the link to the area "flyer" is not the page\'s address.');

// --- The withdrawal button's script ------------------------------------------------------

$germanized = ['Vendidero\\OrderWithdrawalButton\\Package', 'localize_printed_scripts'];

if (class_exists($germanized[0])) {
    foreach (['wp_print_scripts', 'wp_print_footer_scripts'] as $hook) {
        $expect(
            has_action($hook, $germanized) === false && has_action($hook, [WithdrawalScript::class, 'localize']) === 5,
            "Germanized hands the withdrawal button's script its data another way at {$hook}: check Performance\\WithdrawalScript against it.",
        );
    }

    $mailer = new ReflectionProperty(WC_Emails::class, 'instance');
    $kept = $mailer->getValue();

    try {
        // A page without the withdrawal form: WooCommerce's mailer is not set up for it.
        $mailer->setValue(null, null);
        $set = did_action('woocommerce_email');

        ob_start();
        do_action('wp_print_scripts');
        ob_end_clean();

        $expect(did_action('woocommerce_email') === $set && $mailer->getValue() === null, 'A page without the withdrawal form still sets up every e-mail of the shop while its scripts are printed.');

        // The withdrawal form: its script is handed the link to support, as before.
        call_user_func([$germanized[0], 'register_scripts']);
        wp_enqueue_script('eu-owb-woocommerce');

        ob_start();
        do_action('wp_print_scripts');
        ob_end_clean();

        $data = (string) wp_scripts()->get_data('eu-owb-woocommerce', 'data');

        $expect(str_contains($data, 'eu_owb_woocommerce_order_withdrawal_params') && str_contains($data, 'mailto:'), 'The withdrawal form\'s script is no longer handed its data and the link to support.');
    } finally {
        wp_dequeue_script('eu-owb-woocommerce');
        $mailer->setValue(null, $kept);
    }
}

// --- Fonts ------------------------------------------------------------------------------

$fonts = static fn (): int|false => has_action('wp_head', 'wp_print_font_faces');

try {
    $expect($fonts() === 50, 'WordPress no longer prints its fonts at wp_head 50: check the theme\'s inc/cleanup.php against it.');

    foreach (['stiqon_declare_lean_page', 'stiqon_declare_shop_page'] as $declare) {
        $declare();
        $expect($fonts() === false, "After {$declare}() WordPress still works out which fonts to print.");
        add_action('wp_head', 'wp_print_font_faces', 50);
    }

    // A page from the editor may use fonts set up in the administration.
    stiqon_declare_written_page();
    $expect($fonts() === 50, 'After stiqon_declare_written_page() WordPress no longer prints the fonts set up for the editor.');
} finally {
    unset($GLOBALS['stiqon_lean_page'], $GLOBALS['stiqon_shop_page'], $GLOBALS['stiqon_written_page']);
    add_action('wp_head', 'wp_print_font_faces', 50);
    add_action('wp_enqueue_scripts', 'wp_enqueue_global_styles');
    add_action('wp_footer', 'wp_enqueue_global_styles', 1);
}

// --- How many products each area lists ------------------------------------------------

/** What an area's page lists, asked for the area alone – as the home page asked, for every area. */
$listed = static fn (string $slug): int => count(wc_get_products(['category' => [$slug], 'status' => 'publish', 'visibility' => 'catalog', 'has_password' => false, 'limit' => -1, 'return' => 'ids']));

$counted = static function (string $when) use ($expect, $listed): void {
    $slugs = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'slugs']);

    foreach ([...(is_array($slugs) ? $slugs : []), 'gibt-es-nicht'] as $slug) {
        $expect(Gallery::count($slug) === $listed($slug), "{$when}: the home page counts ".Gallery::count($slug)." products in {$slug}, its page lists {$listed($slug)}.");
    }
};

/** As after a product was saved: what was counted is no longer valid. */
$saved = static function (): void {
    wp_cache_set_posts_last_changed();
    wp_cache_set_terms_last_changed();
};

/**
 * As on a request after that: no category of products read yet, and WooCommerce's own
 * counts of them thrown away, as it does when a product changes (_wc_term_recount()).
 */
$cold = static function () use ($saved): void {
    global $wpdb;

    $saved();

    foreach ($wpdb->get_col("SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'product_cat'") as $term) {
        wp_cache_delete((int) $term, 'terms');
    }

    delete_transient('wc_term_counts');
};

// Once before counting, so that both counts find the same done: what a request sets up for its first product query.
Gallery::count('sticker');

$cold();
$one = count($queries(static fn () => Gallery::count('sticker')));

$cold();
$all = count($queries(static function (): void {
    foreach (array_keys(stiqon_required_pages()) as $slug) {
        Gallery::count($slug);
    }
}));

// All of them at once: the products, their categories, and the categories above them.
$expect($all === $one, "Counting the products of all areas takes {$all} queries, of one area {$one}: the areas are counted one by one.");
// The products and their categories, the categories' own rows, and what a product query looks up first (2 here).
$expect($all <= 6, "Counting the products of all areas takes {$all} queries instead of a handful.");
$counted('As set up');

$sticker = get_term_by('slug', 'sticker', 'product_cat');
$round = wc_get_product(get_page_by_path('runde-sticker', OBJECT, 'product'));
$hiding = get_option('woocommerce_hide_out_of_stock_items');
$below = null;

if ($sticker instanceof WP_Term && $round instanceof WC_Product) {
    $id = $round->get_id();
    $filed = wp_get_object_terms($id, 'product_cat', ['fields' => 'ids']);

    try {
        // Filed under a new category below "Sticker" alone: counted there and under "Sticker".
        $below = wp_insert_term('Prüfung Unterkategorie', 'product_cat', ['parent' => $sticker->term_id, 'slug' => 'pruefung-unterkategorie']);
        wp_set_object_terms($id, [(int) $below['term_id']], 'product_cat');
        $counted('Filed under a category below its area');

        wp_set_object_terms($id, array_map('intval', (array) $filed), 'product_cat');

        // Shown in search only, behind a password, a draft: in no area.
        $round->set_catalog_visibility('search');
        $round->save();
        $counted('Shown in search only');
        $round->set_catalog_visibility('visible');
        $round->save();

        wp_update_post(['ID' => $id, 'post_password' => 'geheim']);
        $counted('Behind a password');
        wp_update_post(['ID' => $id, 'post_password' => '']);

        wp_update_post(['ID' => $id, 'post_status' => 'draft']);
        $counted('As a draft');
        wp_update_post(['ID' => $id, 'post_status' => 'publish']);

        // Sold out, where the shop hides that in WooCommerce's own lists: an area's page lists it all the same.
        update_option('woocommerce_hide_out_of_stock_items', 'yes');
        wp_set_object_terms($id, 'outofstock', 'product_visibility', true);
        $counted('Sold out, where the shop hides that');
    } finally {
        wp_remove_object_terms($id, 'outofstock', 'product_visibility');
        update_option('woocommerce_hide_out_of_stock_items', $hiding);
        wp_update_post(['ID' => $id, 'post_password' => '', 'post_status' => 'publish']);
        wp_set_object_terms($id, array_map('intval', (array) $filed), 'product_cat');

        if (is_array($below)) {
            wp_delete_term((int) $below['term_id'], 'product_cat');
        }

        $round = wc_get_product($id);

        if ($round instanceof WC_Product && $round->get_catalog_visibility() !== 'visible') {
            $round->set_catalog_visibility('visible');
            $round->save();
        }
    }
}

// Areas whose products are all filed below them: those areas are read for the count a level at a time,
// together – one by one, each would cost a query.
$below = [];
$moved = [];

try {
    foreach (array_keys(stiqon_required_pages()) as $slug) {
        $area = get_term_by('slug', $slug, 'product_cat');

        if (count($below) === 2 || ! $area instanceof WP_Term || $listed($slug) === 0) {
            continue;
        }

        $sub = wp_insert_term("Prüfung unter {$slug}", 'product_cat', ['parent' => $area->term_id, 'slug' => "pruefung-unter-{$slug}"]);

        if (! is_array($sub)) {
            continue;
        }

        $below[] = (int) $sub['term_id'];

        foreach (wc_get_products(['category' => [$slug], 'status' => 'any', 'limit' => -1, 'return' => 'ids']) as $id) {
            $categories = array_map('intval', (array) wp_get_object_terms((int) $id, 'product_cat', ['fields' => 'ids']));
            $moved[(int) $id] ??= $categories;
            wp_set_object_terms((int) $id, [...array_diff($categories, [$area->term_id]), (int) $sub['term_id']], 'product_cat');
        }
    }

    $cold();
    $deep = count($queries(static function (): void {
        foreach (array_keys(stiqon_required_pages()) as $slug) {
            Gallery::count($slug);
        }
    }));

    $expect(count($below) === 2 && $deep <= $all + 1, "With the products of two areas filed below them alone, counting takes {$deep} queries instead of {$all} and one for the level above: the areas are read one by one.");
    $counted('Filed below their areas alone');
} finally {
    foreach ($moved as $id => $categories) {
        wp_set_object_terms($id, $categories, 'product_cat');
    }

    foreach ($below as $term) {
        wp_delete_term($term, 'product_cat');
    }
}

$counted('Back as set up');

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('Pages ask the database for what they need once, and are told what they were told before.');
