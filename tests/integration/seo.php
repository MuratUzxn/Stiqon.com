<?php
/**
 * What the theme tells search engines, for the cases the browser tests do not
 * reach: an SEO plugin that takes over, a short description with markup, a
 * product behind a password or with its own photo, products the sitemap leaves
 * out.
 *
 *   tools/dev/wp.sh eval-file tests/integration/seo.php
 */

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

// The page being drawn, as WordPress sets it up for an address – [] being the home page.
$main = $GLOBALS['wp_the_query'] ?? null;

$visit = static function (array $vars): void {
    $query = new WP_Query();
    $query->query($vars);
    $GLOBALS['wp_the_query'] = $query;
    $GLOBALS['wp_query'] = $query;
};

$head = static function (): string {
    ob_start();
    stiqon_head_meta();

    return (string) ob_get_clean();
};

// What the checks change goes back, and what they make goes again – whatever they found.
$public = get_option('blog_public');
$icon = get_option('site_icon');
$made = [];

try {
    // The local site asks search engines to stay away; these checks need it open.
    update_option('blog_public', '1');

    $visit([]);
    $expect(is_front_page() && str_contains($head(), '<meta name="description" content="Werbemittel mit Ihrem Motiv'), 'The home page is not described: '.$head());
    $expect(substr_count($head(), 'rel="canonical"') === 1, 'The home page does not name its canonical address once: '.$head());
    $expect(substr_count($head(), '<script type="application/ld+json">') === 1, 'The home page does not say who runs the shop: '.$head());

    // An SEO plugin prints the same – and only it.
    add_filter('stiqon_seo_plugin_active', '__return_true');
    $expect($head() === '', 'With an SEO plugin active, the theme still prints into the head: '.$head());
    remove_filter('stiqon_seo_plugin_active', '__return_true');

    // Nor does it hand WooCommerce a product's path then: the plugin prints its own. (How many
    // paths WooCommerce was handed by one call.)
    $crumbs = static function (int $id): int {
        global $product;

        $product = wc_get_product($id);
        $paths = static fn (): int => count(array_filter((array) WC()->structured_data->get_data(), static fn (mixed $node): bool => is_array($node) && ($node['@type'] ?? '') === 'BreadcrumbList'));
        $before = $paths();
        stiqon_product_breadcrumb_data();

        return $paths() - $before;
    };

    $example = wc_get_product_id_by_sku('beispiel-runde-sticker');
    $visit(['p' => $example, 'post_type' => 'product']);
    $expect($crumbs($example) === 1, 'A product\'s path is not handed to WooCommerce.');
    add_filter('stiqon_seo_plugin_active', '__return_true');
    $expect($crumbs($example) === 0, 'With an SEO plugin active, the theme still hands WooCommerce a product\'s path.');
    remove_filter('stiqon_seo_plugin_active', '__return_true');

    // A short description as written in the editor: markup, line breaks and shortcodes become one line of text.
    $product = new WC_Product_Simple();
    $product->set_name('Beschreibung (Prüfung)');
    $product->set_status('publish');
    $product->set_short_description("<p>Für Logo\n und <strong>Siegel</strong>.[gallery]</p>");
    $product->set_description('Beispielprodukt mit Beispielpreisen.');
    $id = $product->save();
    $made[] = $id;

    $visit(['p' => $id, 'post_type' => 'product']);
    $expect(stiqon_meta_description() === 'Für Logo und Siegel.', 'A short description is not turned into one line of text: '.var_export(stiqon_meta_description(), true));

    // Without a short description there is none – the long one is not cut down to one.
    $product->set_short_description('');
    $product->save();
    $visit(['p' => $id, 'post_type' => 'product']);
    $expect(stiqon_meta_description() === null, 'A product without a short description is described by something else: '.var_export(stiqon_meta_description(), true));

    // Behind a password, a page does not show its excerpt – nor does its description.
    $product->set_short_description('Nur mit Passwort.');
    $product->set_post_password('geheim');
    $product->save();
    $visit(['p' => $id, 'post_type' => 'product']);
    $expect(stiqon_meta_description() === null, 'A product behind a password is described by its short description.');

    // The picture a shared link shows: the page's own first – a product photo, once there is one.
    $upload = wp_upload_bits('stiqon-teilen-'.strtolower(wp_generate_password(6, false, false)).'.png', null, (string) file_get_contents(get_theme_file_path('assets/brand/icon-512.png')));
    $photo = $upload['error'] === false ? wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => 'Foto (Prüfung)', 'post_status' => 'inherit'], $upload['file']) : 0;

    if ($photo > 0) {
        $made[] = $photo;
        wp_update_attachment_metadata($photo, ['width' => 512, 'height' => 512, 'file' => _wp_relative_upload_path($upload['file']), 'sizes' => []]);
        update_post_meta($photo, '_wp_attachment_image_alt', 'Foto des Produkts (Prüfung)');

        $product->set_post_password('');
        $product->set_image_id($photo);
        $product->save();
        $visit(['p' => $id, 'post_type' => 'product']);
        $image = stiqon_share_image();
        $expect($image['url'] === wp_get_attachment_url($photo) && $image['alt'] === 'Foto des Produkts (Prüfung)', 'A product\'s own photo is not the picture its link is shared with: '.$image['url']);

        // Behind a password, the photo stays as hidden as the product.
        $product->set_post_password('geheim');
        $product->save();
        $visit(['p' => $id, 'post_type' => 'product']);
        $image = stiqon_share_image();
        $expect($image['url'] !== wp_get_attachment_url($photo) && $image['alt'] !== 'Foto des Produkts (Prüfung)', 'A product behind a password is shared with its own photo.');
        $product->set_post_password('');
        $product->save();

        // Without a picture of its own, the home page is shown with the site icon, once one is chosen.
        update_option('site_icon', $photo);
        $visit([]);
        $expect(stiqon_share_image()['url'] === wp_get_attachment_url($photo), 'The home page is not shared with the site icon: '.stiqon_share_image()['url']);
        update_option('site_icon', $icon);
    } else {
        $problems[] = 'Could not upload a photo for the check of link previews.';
    }

    // The sitemap of products leaves out a product hidden from catalogue and search alike, and one
    // behind a password – not one that is only left out of the catalogue. (The sitemap's own list,
    // as WordPress builds it for a request: this one began with the site closed to search engines.)
    $kept = [];

    foreach (['versteckt' => ['hidden', ''], 'nur-suche' => ['search', ''], 'passwort' => ['visible', 'geheim']] as $name => [$visibility, $password]) {
        $item = new WC_Product_Simple();
        $item->set_name("Sitemap (Prüfung, {$name})");
        $item->set_status('publish');
        $item->set_catalog_visibility($visibility);
        $item->set_post_password($password);
        $kept[$name] = $item->save();
        $made[] = $kept[$name];
    }

    $listed = array_column((new WP_Sitemaps_Posts())->get_url_list(1, 'product'), 'loc');
    $expect(! in_array(get_permalink($kept['versteckt']), $listed, true), 'A hidden product is listed in the sitemap.');
    $expect(! in_array(get_permalink($kept['passwort']), $listed, true), 'A product behind a password is listed in the sitemap.');
    $expect(in_array(get_permalink($kept['nur-suche']), $listed, true), 'A product left out of the catalogue only is missing from the sitemap.');
    $expect(in_array(get_permalink($example), $listed, true), 'A visible product is missing from the sitemap.');
} finally {
    foreach ($made as $post) {
        get_post_type($post) === 'attachment' ? wp_delete_attachment($post, true) : wp_delete_post($post, true);
    }

    update_option('site_icon', $icon);
    update_option('blog_public', $public);
    $GLOBALS['wp_the_query'] = $main;
    $GLOBALS['wp_query'] = $main;
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('The theme describes pages in the shop\'s own words, leaves the head to an SEO plugin and lists in the sitemap what is to be found.');
