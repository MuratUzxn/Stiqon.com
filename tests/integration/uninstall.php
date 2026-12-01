<?php
/**
 * Deleting the plugin (its uninstall.php) removes what the plugin keeps for
 * itself – its settings, the search index, the login brake's counts – and
 * nothing that belongs to the shop. Afterwards the site is put back as it was.
 *
 *   tools/dev/wp.sh eval-file tests/integration/uninstall.php
 */

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

$own = ['stiqon_shop_defaults_applied', 'stiqon_shop_rules', 'stiqon_shop_design_rules', 'stiqon_shop_design_media'];
$kept = array_combine($own, array_map(static fn (string $option): mixed => get_option($option, null), $own));
$brake = 'stiqon_login_'.wp_hash('uninstall check '.wp_generate_password(8, false, false));

set_transient('stiqon_search_index', ['probe'], 600);
set_transient($brake, ['failures' => [time()], 'until' => 0], 600);
set_transient('stiqon_loginless_probe', 'stays', 600);

$shop = [
    'products' => (int) wp_count_posts('product')->publish,
    'references' => (int) wp_count_posts('stiqon_referenz')->publish,
    'designs' => (int) wp_count_posts('stiqon_design')->publish,
    'media' => (int) wp_count_terms(['taxonomy' => 'stiqon_design_medium', 'hide_empty' => false]),
    'city' => get_option('woocommerce_store_city'),
    'privacy' => get_option('show_avatars'),
];

define('WP_UNINSTALL_PLUGIN', 'stiqon-shop/stiqon-shop.php');
include WP_PLUGIN_DIR.'/stiqon-shop/uninstall.php';

// The plugin removes rows from the options table itself; this request's own cache still
// remembers them, as the request that deletes a plugin would.
wp_cache_flush();

foreach ($own as $option) {
    $expect(get_option($option, 'gone') === 'gone', "Deleting the plugin leaves its setting {$option} behind.");
}

$expect(get_transient('stiqon_search_index') === false, 'Deleting the plugin leaves the search index behind.');
$expect(get_transient($brake) === false, 'Deleting the plugin leaves the login brake\'s counts behind.');
$expect(get_transient('stiqon_loginless_probe') === 'stays', 'Deleting the plugin removes a transient that only begins like the login brake\'s.');
$expect((int) wp_count_posts('product')->publish === $shop['products'], 'Deleting the plugin removes products.');
$expect((int) wp_count_posts('stiqon_referenz')->publish === $shop['references'], 'Deleting the plugin removes references.');
$expect((int) wp_count_posts('stiqon_design')->publish === $shop['designs'], 'Deleting the plugin removes designs.');
$expect((int) wp_count_terms(['taxonomy' => 'stiqon_design_medium', 'hide_empty' => false]) === $shop['media'], 'Deleting the plugin removes the media of the designs.');
$expect(get_option('woocommerce_store_city') === $shop['city'] && get_option('show_avatars') === $shop['privacy'], 'Deleting the plugin changes the shop\'s settings.');

// Back as it was.
foreach ($kept as $option => $value) {
    if ($value !== null) {
        update_option($option, $value, false);
    }
}

delete_transient('stiqon_loginless_probe');

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('Deleting the plugin removes its own settings and leaves the shop\'s.');
