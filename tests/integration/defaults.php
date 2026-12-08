<?php
/**
 * The plugin's privacy defaults are a starting point. A setting the owner
 * changes afterwards has to survive switching the plugin off and on again.
 *
 *   tools/dev/wp.sh eval-file tests/integration/defaults.php
 */

use Stiqon\Shop\Setup\Defaults;

$run = static fn (string $command): array => (array) WP_CLI::runcommand($command, ['return' => 'all', 'exit_error' => false, 'launch' => true]);

$problems = [];
$applied = (array) get_option(Defaults::APPLIED, []);

if (array_diff(array_keys(Defaults::PRIVACY), $applied) !== []) {
    $problems[] = 'Not every default is recorded as applied: '.implode(', ', array_diff(array_keys(Defaults::PRIVACY), $applied));
}

$option = 'show_avatars';
$default = Defaults::PRIVACY[$option];

try {
    // The owner decides otherwise …
    $run("option update {$option} 1");
    // … and later the plugin is switched off and on, as happens during an update.
    $run('plugin deactivate stiqon-shop');
    $run('plugin activate stiqon-shop');

    $after = trim((string) ($run("option get {$option}")['stdout'] ?? ''));

    if ($after !== '1') {
        $problems[] = "Reactivating the plugin put {$option} back to \"{$after}\" although the owner had changed it.";
    }
} finally {
    $run('plugin activate stiqon-shop');
    $run("option update {$option} {$default}");
}

// WooCommerce's promotions follow its setting for suggestions: switched off, none are fetched.
$suggestions = static fn (string $value): Closure => static fn (): string => $value;
$fetched = [];
$guard = static function (mixed $pre, array $args, string $url) use (&$fetched): WP_Error {
    $fetched[] = $url;

    return new WP_Error('stiqon_check', 'This check sends nothing.');
};
$stored = [];

foreach (['_transient_woocommerce_marketplace_promotions_v2', '_transient_timeout_woocommerce_marketplace_promotions_v2'] as $name) {
    $stored[$name] = get_option($name, null);
}

add_filter('pre_http_request', $guard, PHP_INT_MAX, 3);
add_filter('pre_option_woocommerce_show_marketplace_suggestions', $off = $suggestions('no'));

try {
    if (apply_filters('woocommerce_marketplace_suppress_promotions', false) !== true) {
        $problems[] = 'With suggestions of extensions switched off, WooCommerce still shows its promotions.';
    }

    if (! class_exists('WC_Admin_Marketplace_Promotions')) {
        $problems[] = 'WooCommerce\'s promotions are not where this check looks for them (WC_Admin_Marketplace_Promotions).';
    } else {
        WC_Admin_Marketplace_Promotions::update_promotions();

        if ($fetched !== []) {
            $problems[] = 'With suggestions of extensions switched off, WooCommerce still fetches its promotions: '.implode(', ', $fetched);
        }
    }

    remove_filter('pre_option_woocommerce_show_marketplace_suggestions', $off);
    add_filter('pre_option_woocommerce_show_marketplace_suggestions', $on = $suggestions('yes'));

    if (apply_filters('woocommerce_marketplace_suppress_promotions', false) !== false) {
        $problems[] = 'With suggestions of extensions switched on again, WooCommerce\'s promotions stay away.';
    }
} finally {
    remove_filter('pre_http_request', $guard, PHP_INT_MAX);
    remove_filter('pre_option_woocommerce_show_marketplace_suggestions', $off);
    remove_filter('pre_option_woocommerce_show_marketplace_suggestions', $on ?? $off);

    foreach ($stored as $name => $value) {
        $value === null ? delete_option($name) : update_option($name, $value, false);
    }
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('The defaults are applied once; later changes by the owner stay.');
