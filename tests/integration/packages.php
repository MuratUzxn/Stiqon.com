<?php
/**
 * A site installed from the packages (tools/release/build-packages.sh,
 * tools/dev/setup-wordpress.sh --from-packages): theme and plugin are copies
 * WordPress' installer unpacked – not links into the repository – complete,
 * and without what only the repository needs.
 *
 *   tools/dev/wp.sh eval-file tests/integration/packages.php
 */

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

$theme = get_theme_root().'/stiqon';
$plugin = WP_PLUGIN_DIR.'/stiqon-shop';

foreach (['theme' => $theme, 'plugin' => $plugin] as $what => $directory) {
    $expect(is_dir($directory) && ! is_link($directory), "The {$what} is not an unpacked copy but ".(is_link($directory) ? 'a link to '.readlink($directory) : 'missing').': this check is for a site built with --from-packages.');
}

$expect(wp_get_theme()->get_stylesheet() === 'stiqon', 'The theme from the package is not the active theme.');
$expect(is_plugin_active('stiqon-shop/stiqon-shop.php'), 'The plugin from the package is not active.');

// Complete: the theme's build is in its package, and the theme finds everything it needs.
$expect(is_file($theme.'/assets/build/manifest.json'), 'The theme\'s package lacks its built styles and scripts.');
$expect(stiqon_setup_problems() === [], 'The theme from the package reports: '.implode(' ', stiqon_setup_problems()));
$expect(is_file($plugin.'/uninstall.php'), 'The plugin\'s package lacks what deleting it runs.');

// The register of designs: its two templates, and the script of a design's page – a file
// of its own in the build, which the page's script fetches on demand.
foreach (['archive-stiqon_design.php', 'single-stiqon_design.php'] as $template) {
    $expect(is_file($theme.'/'.$template), "The theme's package lacks {$template}.");
}

$design = stiqon_build_manifest()['assets/src/js/design.js']['file'] ?? null;
$expect(stiqon_built_asset('assets/src/js/design.js') !== null && is_file($theme.'/assets/build/'.$design), 'The theme\'s build in the package has no script for a design\'s page ('.($design ?? 'not in the manifest').').');

// Versions that agree: the plugin's header, its code, the theme's header.
require_once ABSPATH.'wp-admin/includes/plugin.php';
$header = get_plugin_data($plugin.'/stiqon-shop.php', false, false)['Version'] ?? '';
$expect($header !== '' && $header === \Stiqon\Shop\Plugin::VERSION, "The plugin's header ({$header}) and its code (".\Stiqon\Shop\Plugin::VERSION.') name different versions.');
$expect(wp_get_theme('stiqon')->get('Version') === $header, 'Theme and plugin from the packages name different versions.');

// Nothing that only the repository needs.
foreach ([$theme.'/assets/src', $theme.'/node_modules', $plugin.'/tests'] as $path) {
    $expect(! file_exists($path), "The packages bring along {$path}.");
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('Theme and plugin are installed from complete packages.');
