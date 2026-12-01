<?php
/**
 * Switching the plugin off and deleting it, as the administration does: each
 * step a request of its own, the deletion (uninstall.php) in one without the
 * plugin. tests/integration/run.sh calls this file once per step:
 *
 *   before   with the plugin on: marks what has to go and what has to stay, and
 *            changes one of the plugin's privacy defaults, as an owner may
 *   off      after `wp plugin deactivate`: /referenzen/ and /design/ are no
 *            addresses any more – then their rules are put back, as a plugin
 *            switched off without its hook (its folder gone missing, say) leaves them
 *   deleted  after `wp plugin uninstall --skip-delete`: the plugin's own
 *            settings, search index and login counts are gone; the shop's
 *            products, references, designs and settings are not
 *   again    after `wp plugin activate`: the owner's change has survived, the
 *            addresses are back, the plugin's own settings are as they were – and
 *            the site is put back as it was
 */

use Stiqon\Shop\Setup\Defaults;

$step = $args[0] ?? '';
$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

// Kept between the steps, which are requests of their own. Not the plugin's: deleting it
// must leave this alone.
$memo = 'stiqon_uninstall_check';

// The setting an owner changes against the plugin's default: profile pictures on.
$choice = 'show_avatars';

$referenceRules = static function (): array {
    return array_filter((array) get_option('rewrite_rules', []), static fn (mixed $query): bool => is_string($query) && str_contains($query, 'stiqon_referenz'));
};

$designRules = static function (): array {
    return array_filter((array) get_option('rewrite_rules', []), static fn (mixed $query): bool => is_string($query) && str_contains($query, 'stiqon_design'));
};

// The plugin's own settings that deleting it removes, each with its value and whether WordPress
// loads it with every request. Added again, the plugin writes them anew – as they were.
$own = static function (): array {
    global $wpdb;

    $names = ['stiqon_shop_rules', 'stiqon_shop_design_rules', 'stiqon_shop_design_media'];
    $rows = $wpdb->get_results($wpdb->prepare("SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name IN (".implode(', ', array_fill(0, count($names), '%s')).')', ...$names), ARRAY_A);

    return array_column($rows, null, 'option_name');
};

$shop = static function (): array {
    global $wpdb;

    // Counted in the database: without the plugin WordPress no longer knows the types and their terms.
    $posts = static fn (string $type): int => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", $type));
    $terms = static fn (string $taxonomy): int => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $taxonomy));

    return [
        'products' => (int) wp_count_posts('product')->publish,
        'references' => $posts('stiqon_referenz'),
        'designs' => $posts('stiqon_design'),
        'media' => $terms('stiqon_design_medium'),
        'occasions' => $terms('stiqon_design_occasion'),
        'city' => get_option('woocommerce_store_city'),
    ];
};

switch ($step) {
    case 'before':
        if (! class_exists(Defaults::class) || $referenceRules() === [] || $designRules() === []) {
            WP_CLI::error('The plugin is not on, or WordPress has not learnt /referenzen/ and /design/: nothing to check against.');
        }

        $brake = 'stiqon_login_'.wp_hash('uninstall check '.wp_generate_password(8, false, false));
        $owner = Defaults::PRIVACY[$choice] === '0' ? '1' : '0';

        update_option($memo, [
            'shop' => $shop(),
            'applied' => get_option(Defaults::APPLIED),
            'own' => $own(),
            'choice' => get_option($choice),
            'owner' => $owner,
            'brake' => $brake,
            'rules' => get_option('rewrite_rules'),
        ], false);

        update_option($choice, $owner);
        set_transient('stiqon_search_index', ['probe'], 600);
        set_transient($brake, ['failures' => [time()], 'until' => 0], 600);
        set_transient('stiqon_loginless_probe', 'stays', 600);

        WP_CLI::success('Marked what deleting the plugin has to remove and to keep.');

        return;

    case 'off':
        $expect($referenceRules() === [], 'Switched off, the plugin leaves /referenzen/ among WordPress\' addresses – there it shows the front page instead of "not found": '.implode(', ', array_keys($referenceRules())));
        $expect($designRules() === [], 'Switched off, the plugin leaves /design/ among WordPress\' addresses – there it shows the front page instead of "not found": '.implode(', ', array_keys($designRules())));
        $expect(get_option('stiqon_shop_rules', 'gone') === 'gone' && get_option('stiqon_shop_design_rules', 'gone') === 'gone', 'Switched off, the plugin still says WordPress knows its addresses – switched on again, it would not teach them anew.');

        // As a plugin that was switched off without its hook leaves them: deleting it has to take
        // them out by itself.
        $before = (array) get_option($memo, []);

        if (is_array($before['rules'] ?? null)) {
            update_option('rewrite_rules', $before['rules']);
        }

        $expect($referenceRules() !== [] && $designRules() !== [], 'The rules of /referenzen/ and /design/ could not be put back for the next step.');

        break;

    case 'deleted':
        $before = (array) get_option($memo, []);

        $expect($before !== [], 'The step "before" has not run.');

        foreach (array_keys($before['own'] ?? []) as $option) {
            $expect(get_option($option, 'gone') === 'gone', "Deleting the plugin leaves its setting {$option} behind.");
        }

        $expect(get_transient('stiqon_search_index') === false, 'Deleting the plugin leaves the search index behind.');
        $expect(get_transient($before['brake'] ?? '') === false, 'Deleting the plugin leaves the login brake\'s counts behind.');
        $expect(get_transient('stiqon_loginless_probe') === 'stays', 'Deleting the plugin removes a transient that only begins like the login brake\'s.');
        $expect(get_option('stiqon_shop_defaults_applied') === ($before['applied'] ?? null), 'Deleting the plugin forgets which defaults it has applied: added again, it would put back what the owner has changed since.');
        $expect($shop() === ($before['shop'] ?? null), 'Deleting the plugin changes the shop\'s products, references, designs or settings: '.wp_json_encode($shop()).'.');
        $expect(get_option($choice) === ($before['owner'] ?? null), 'Deleting the plugin undoes a setting the owner has changed.');
        $expect($referenceRules() === [], 'Deleted, the plugin leaves /referenzen/ among WordPress\' addresses.');
        $expect($designRules() === [], 'Deleted, the plugin leaves /design/ among WordPress\' addresses.');

        break;

    case 'again':
        $before = (array) get_option($memo, []);

        if ($before !== []) {
            $expect(get_option($choice) === $before['owner'], 'Added again, the plugin puts its default back over a setting the owner has changed.');
            $expect($referenceRules() !== [], 'Switched on again, the plugin does not teach WordPress /referenzen/ anew.');
            $expect($designRules() !== [], 'Switched on again, the plugin does not teach WordPress /design/ anew.');

            // Written anew by the plugin itself: with their values, loaded along with every request
            // or not, as before.
            $autoload = static fn (array $rows): string => (string) wp_json_encode(array_map(static fn (array $row): string => $row['autoload'], $rows));
            $expect($own() == ($before['own'] ?? null), 'Added again, the plugin\'s settings are not as they were, with their values and autoload '.$autoload($before['own'] ?? []).': '.$autoload($own()).'.');

            // Back as it was.
            update_option($choice, $before['choice']);
        }

        delete_transient('stiqon_loginless_probe');
        delete_option($memo);

        break;

    default:
        WP_CLI::error('Which step? before, off, deleted or again.');
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success(match ($step) {
    'off' => 'Switched off, the plugin has taken /referenzen/ and /design/ out of WordPress\' addresses.',
    'deleted' => 'Deleting the plugin removes its own settings and leaves the shop\'s.',
    'again' => 'Added again, the plugin keeps the owner\'s settings and teaches /referenzen/ and /design/ anew.',
});
