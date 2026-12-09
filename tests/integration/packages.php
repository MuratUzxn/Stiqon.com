<?php
/**
 * A site installed from the packages (tools/release/build-packages.sh,
 * tools/dev/setup-wordpress.sh --from-packages): theme and plugin are copies
 * WordPress' installer unpacked – not links into the repository – file for
 * file what the packages hold, complete, and without what only the repository
 * needs. (That the packages hold every file of the repository's theme and
 * plugin, the build script checks as it makes them.)
 *
 *   tools/dev/wp.sh eval-file tests/integration/packages.php <directory of the packages>
 */

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

$packages = (string) ($args[0] ?? '');
$theme = get_theme_root().'/stiqon';
$plugin = WP_PLUGIN_DIR.'/stiqon-shop';

foreach (['theme' => $theme, 'plugin' => $plugin] as $what => $directory) {
    $expect(is_dir($directory) && ! is_link($directory), "The {$what} is not an unpacked copy but ".(is_link($directory) ? 'a link to '.readlink($directory) : 'missing').': this check is for a site built with --from-packages.');
}

$expect(wp_get_theme()->get_stylesheet() === 'stiqon', 'The theme from the package is not the active theme.');
$expect(is_plugin_active('stiqon-shop/stiqon-shop.php'), 'The plugin from the package is not active.');

// File for file what the packages hold: nothing missing, nothing changed, nothing more.
if (! class_exists(ZipArchive::class)) {
    $problems[] = 'PHP\'s zip extension is missing: the copies cannot be compared with the packages.';
} elseif (! is_file($packages.'/stiqon-theme.zip') || ! is_file($packages.'/stiqon-shop.zip')) {
    $problems[] = 'Which packages? Name their directory: wp eval-file tests/integration/packages.php <directory>.';
} else {
    foreach (['stiqon-theme.zip' => [get_theme_root(), 'stiqon'], 'stiqon-shop.zip' => [WP_PLUGIN_DIR, 'stiqon-shop']] as $package => [$root, $folder]) {
        $zip = new ZipArchive();

        if ($zip->open($packages.'/'.$package, ZipArchive::RDONLY) !== true) {
            $problems[] = "{$package} cannot be read.";

            continue;
        }

        $held = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);

            if (! str_ends_with($entry['name'], '/')) {
                $held[$entry['name']] = $entry;
            }
        }

        $zip->close();

        $differing = array_keys(array_filter($held, static function (array $entry) use ($root): bool {
            $path = $root.'/'.$entry['name'];

            return ! is_file($path) || filesize($path) !== $entry['size'] || hash_file('crc32b', $path) !== sprintf('%08x', $entry['crc']);
        }));

        $installed = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $installed[] = $folder.'/'.substr($file->getPathname(), strlen($root.'/'.$folder) + 1);
        }

        $extra = array_diff($installed, array_keys($held));

        $expect($held !== [] && array_keys($held) === array_filter(array_keys($held), static fn (string $name): bool => str_starts_with($name, $folder.'/')), "{$package} does not unpack into one folder \"{$folder}\".");
        $expect($differing === [], "The site's copy differs from {$package} in: ".implode(', ', array_slice($differing, 0, 10)).(count($differing) > 10 ? ' …' : '').'.');
        $expect($extra === [], "The site's copy holds files that {$package} does not: ".implode(', ', array_slice($extra, 0, 10)).(count($extra) > 10 ? ' …' : '').'.');
    }
}

// Complete: the theme's build is in its package with every file it names, and the theme finds
// everything it needs.
$expect(is_file($theme.'/assets/build/manifest.json'), 'The theme\'s package lacks its built styles and scripts.');

$named = [];

foreach (stiqon_build_manifest() as $entry) {
    foreach ([$entry['file'] ?? null, ...(array) ($entry['css'] ?? []), ...(array) ($entry['assets'] ?? [])] as $file) {
        if (is_string($file) && $file !== '') {
            $named[$file] = is_file($theme.'/assets/build/'.$file);
        }
    }
}

$expect($named !== [] && ! in_array(false, $named, true), 'The theme\'s build names files its package lacks: '.implode(', ', array_keys($named, false, true)).'.');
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
// And the version names the build (tools/release/build-packages.sh): WordPress' screen for replacing
// an installed package shows both versions – they must tell which build is the newer.
$expect(preg_match('/\+\d{8}\.\d{4}\.[0-9a-f]{7,}$/', $header) === 1, "The packages' version ({$header}) does not name their build.");

// Nothing that only the repository needs.
foreach ([$theme.'/assets/src', $theme.'/node_modules', $plugin.'/tests'] as $path) {
    $expect(! file_exists($path), "The packages bring along {$path}.");
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('Theme and plugin are installed from complete packages.');
