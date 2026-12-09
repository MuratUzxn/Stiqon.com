<?php
/**
 * The theme and the plugin must survive being switched on in either order: a
 * shop owner may well activate the theme first and the plugin afterwards. And
 * the plugin's addresses come back after it was off, also without its
 * deactivation hook.
 *
 *   tools/dev/wp.sh eval-file tests/integration/activation-order.php
 */

use Stiqon\Shop\Catalog\Areas;
use Stiqon\Shop\Content\Designs;

$run = static fn (string $command): array => (array) WP_CLI::runcommand($command, ['return' => 'all', 'exit_error' => false, 'launch' => true]);
$failed = static fn (array $result): bool => ($result['return_code'] ?? 1) !== 0;
$said = static fn (array $result): string => trim((string) ($result['stderr'] ?? ''));

// Which of the lists the plugin gives an address – /design/ and /referenzen/ – the rules
// WordPress keeps for its addresses lack. Read as stored, past this request's cache: the
// commands here write them in processes of their own, and a request with the plugin would
// learn the addresses before it could tell.
$lists = ['design/?$', 'referenzen/?$'];
$unknown = static function () use ($lists): array {
    global $wpdb;

    $rules = maybe_unserialize((string) $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = 'rewrite_rules'"));

    return array_values(array_diff($lists, array_keys(is_array($rules) ? $rules : [])));
};

// Any other theme will do to switch away to; WordPress ships with a few.
$others = array_values(array_diff(array_keys(wp_get_themes()), ['stiqon']));

if ($others === []) {
    WP_CLI::error('There is no second theme installed to switch to.');
}

$problems = [];

// The plugin can go off without its deactivation hook: once its folder is renamed, as
// docs/INSTALL.de.md advises after a failed update, WordPress just does not load it, and
// the marker of what it taught WordPress stays. Rules rebuilt meanwhile – the permalink
// settings, a theme switch, an update of WooCommerce – lack its lists, and the first
// request with the plugin back has to bring them back. Before the round trip below, whose
// theme switch rebuilds the rules by itself.
$rebuilt = $run('--skip-plugins=stiqon-shop rewrite flush');
$lost = $unknown();
$run('eval "echo \'back\';"');
$back = $unknown();

if ($failed($rebuilt)) {
    $problems[] = 'Rebuilding the rules without the plugin fails: '.$said($rebuilt);
} elseif ($lost !== $lists) {
    $problems[] = 'The rules rebuilt without the plugin still know '.implode(' and ', array_diff($lists, $lost)).', so the check of its return proves nothing.';
} elseif ($back !== []) {
    $problems[] = 'The rules were rebuilt while the plugin was off without its hook; a request with it back leaves WordPress without '.implode(' and ', $back).'.';
}

try {
    // Theme active, plugin off, then the plugin is switched on.
    $run('plugin deactivate stiqon-shop');

    $alone = $run('eval "echo \'loaded\';"');

    if ($failed($alone) || trim((string) ($alone['stdout'] ?? '')) !== 'loaded') {
        $problems[] = 'WordPress does not load with the theme active and the plugin switched off: '.$said($alone);
    }

    $activate = $run('plugin activate stiqon-shop');

    if ($failed($activate)) {
        $problems[] = 'Activating the plugin while the theme is active fails: '.$said($activate);
    }

    // Plugin active, theme switched away and back.
    $away = $run('theme activate '.$others[0]);
    $back = $run('theme activate stiqon');

    if ($failed($away) || $failed($back)) {
        $problems[] = 'Switching the theme away and back fails: '.trim($said($away).' '.$said($back));
    }
} finally {
    // Whatever happened above, the site is left with both switched on.
    $run('plugin activate stiqon-shop');
    $run('theme activate stiqon');
}

$state = $run('eval "echo wp_get_theme()->get_stylesheet().\'|\'.(function_exists(\'stiqon_sticker\') ? \'plugin\' : \'no plugin\');"');

if (trim((string) ($state['stdout'] ?? '')) !== 'stiqon|plugin') {
    $problems[] = 'After the round trip the site is not back to theme and plugin active: '.trim((string) ($state['stdout'] ?? ''));
}

// The plugin gives the lists of designs and references their addresses. WordPress has to
// know them again after the plugin was off – it rebuilds its list of addresses at times,
// and while the plugin is off they are not on it.
$after = $unknown();

if ($after !== []) {
    $problems[] = 'After the plugin was switched off and on, WordPress does not know '.implode(' and ', $after).'.';
}

// The designs have a medium for every area of the theme – also after a while with another
// theme, which names no areas. Read past this request's cache, as the rules are.
wp_cache_flush();
$areas = array_keys(Areas::all());
$media = get_terms(['taxonomy' => Designs::MEDIUM, 'hide_empty' => false, 'fields' => 'slugs', 'slug' => $areas]);

if ($areas === [] || ! is_array($media) || count($media) !== count($areas) || array_diff($areas, $media) !== []) {
    $problems[] = 'After the round trip the areas do not have one medium each; missing: '.implode(', ', array_diff($areas, is_array($media) ? $media : [])).'.';
}

// The plugin is loaded before WooCommerce (plugins load in the order of their
// names). What it declares for its references must not take the picture away
// from products, pages and posts.
$pictures = $run('eval "echo implode(\',\', array_filter([\'product\', \'page\', \'post\', \'stiqon_referenz\'], fn (\$type) => ! current_theme_supports(\'post-thumbnails\', \$type)));"');

if ($failed($pictures) || trim((string) ($pictures['stdout'] ?? '')) !== '') {
    $problems[] = 'These have no "featured image": '.trim((string) ($pictures['stdout'] ?? '')).' '.$said($pictures);
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('Theme and plugin can be activated in either order.');
