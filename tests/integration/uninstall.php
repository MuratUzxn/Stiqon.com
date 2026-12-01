<?php
/**
 * Switching the plugin off and deleting it, as the administration does: each
 * step a request of its own, the deletion (uninstall.php) in one without the
 * plugin. tests/integration/run.sh calls this file once per step:
 *
 *   before   with the plugin on: marks what has to go and what has to stay, and
 *            changes one of the plugin's privacy defaults, as an owner may
 *   off      after `wp plugin deactivate`: /referenzen/ is no address any more –
 *            then its rules are put back, as a plugin switched off without its
 *            hook (its folder gone missing, say) leaves them
 *   deleted  after `wp plugin uninstall --skip-delete`: the plugin's own
 *            settings, search index and login counts are gone; the shop's
 *            products, references and settings are not
 *   again    after `wp plugin activate`: the owner's change has survived, the
 *            address is back – and the site is put back as it was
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

$shop = static fn (): array => [
    'products' => (int) wp_count_posts('product')->publish,
    // Counted in the database: without the plugin WordPress no longer knows the type.
    'references' => (int) $GLOBALS['wpdb']->get_var("SELECT COUNT(*) FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'stiqon_referenz' AND post_status = 'publish'"),
    'city' => get_option('woocommerce_store_city'),
];

switch ($step) {
    case 'before':
        if (! class_exists(Defaults::class) || $referenceRules() === []) {
            WP_CLI::error('The plugin is not on, or WordPress has not learnt /referenzen/: nothing to check against.');
        }

        $brake = 'stiqon_login_'.wp_hash('uninstall check '.wp_generate_password(8, false, false));
        $owner = Defaults::PRIVACY[$choice] === '0' ? '1' : '0';

        update_option($memo, [
            'shop' => $shop(),
            'applied' => get_option(Defaults::APPLIED),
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
        $expect(get_option('stiqon_shop_rules', 'gone') === 'gone', 'Switched off, the plugin still says WordPress knows its addresses – switched on again, it would not teach them anew.');

        // As a plugin that was switched off without its hook leaves them: deleting it has to take
        // them out by itself.
        $before = (array) get_option($memo, []);

        if (is_array($before['rules'] ?? null)) {
            update_option('rewrite_rules', $before['rules']);
        }

        $expect($referenceRules() !== [], 'The rules of /referenzen/ could not be put back for the next step.');

        break;

    case 'deleted':
        $before = (array) get_option($memo, []);

        $expect($before !== [], 'The step "before" has not run.');
        $expect(get_option('stiqon_shop_rules', 'gone') === 'gone', 'Deleting the plugin leaves its setting stiqon_shop_rules behind.');
        $expect(get_transient('stiqon_search_index') === false, 'Deleting the plugin leaves the search index behind.');
        $expect(get_transient($before['brake'] ?? '') === false, 'Deleting the plugin leaves the login brake\'s counts behind.');
        $expect(get_transient('stiqon_loginless_probe') === 'stays', 'Deleting the plugin removes a transient that only begins like the login brake\'s.');
        $expect(get_option('stiqon_shop_defaults_applied') === ($before['applied'] ?? null), 'Deleting the plugin forgets which defaults it has applied: added again, it would put back what the owner has changed since.');
        $expect($shop() === ($before['shop'] ?? null), 'Deleting the plugin changes the shop\'s products, references or settings: '.wp_json_encode($shop()).'.');
        $expect(get_option($choice) === ($before['owner'] ?? null), 'Deleting the plugin undoes a setting the owner has changed.');
        $expect($referenceRules() === [], 'Deleted, the plugin leaves /referenzen/ among WordPress\' addresses.');

        break;

    case 'again':
        $before = (array) get_option($memo, []);

        if ($before !== []) {
            $expect(get_option($choice) === $before['owner'], 'Added again, the plugin puts its default back over a setting the owner has changed.');
            $expect($referenceRules() !== [], 'Switched on again, the plugin does not teach WordPress /referenzen/ anew.');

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
    'off' => 'Switched off, the plugin has taken /referenzen/ out of WordPress\' addresses.',
    'deleted' => 'Deleting the plugin removes its own settings and leaves the shop\'s.',
    'again' => 'Added again, the plugin keeps the owner\'s settings and teaches /referenzen/ anew.',
});
