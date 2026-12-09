<?php
/**
 * What the theme tells search engines, for the cases the browser tests do not
 * reach: an SEO plugin that takes over, a short description with markup, a
 * product behind a password.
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

// The local site asks search engines to stay away; these checks need it open.
$public = get_option('blog_public');
update_option('blog_public', '1');

$visit([]);
$expect(is_front_page() && str_contains($head(), '<meta name="description" content="Werbemittel mit Ihrem Motiv'), 'The home page is not described: '.$head());
$expect(substr_count($head(), 'rel="canonical"') === 1, 'The home page does not name its canonical address once: '.$head());

// An SEO plugin prints the same – and only it.
add_filter('stiqon_seo_plugin_active', '__return_true');
$expect($head() === '', 'With an SEO plugin active, the theme still prints into the head: '.$head());
remove_filter('stiqon_seo_plugin_active', '__return_true');

// A short description as written in the editor: markup, line breaks and shortcodes become one line of text.
$product = new WC_Product_Simple();
$product->set_name('Beschreibung (Prüfung)');
$product->set_status('publish');
$product->set_short_description("<p>Für Logo\n und <strong>Siegel</strong>.[gallery]</p>");
$product->set_description('Beispielprodukt mit Beispielpreisen.');
$id = $product->save();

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

$product->delete(true);

update_option('blog_public', $public);
$GLOBALS['wp_the_query'] = $main;
$GLOBALS['wp_query'] = $main;

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('The theme describes pages in the shop\'s own words, and leaves the head to an SEO plugin.');
