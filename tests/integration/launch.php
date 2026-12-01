<?php
/**
 * The check before opening (Administration → Stiqon → Go-Live-Prüfung) inside
 * the local installation: a site with the local setup's example values is not
 * ready to open and says why; what is put right turns green, an example put
 * back turns it red again.
 *
 *   tools/dev/wp.sh eval-file tests/integration/launch.php
 */

use Stiqon\Shop\Launch\Checks;
use Stiqon\Shop\Launch\Page;
use Stiqon\Shop\Launch\Texts;

require_once ABSPATH.'wp-admin/includes/user.php';

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

$checks = static fn (): array => array_column(Checks::all(), null, 'id');
$found = $checks();

$expect(array_keys($found) === ['legal-pages', 'company', 'bank-details', 'shipping', 'delivery-time', 'example-products', 'payment', 'second-factor', 'https', 'development', 'search-engines', 'updates', 'php', 'cron', 'privacy'], 'The checks are not the expected ones, in that order: '.implode(', ', array_keys($found)).'.');
$expect(array_keys(array_filter($found, static fn (array $check): bool => $check['required'])) === ['legal-pages', 'company', 'bank-details', 'shipping', 'delivery-time', 'example-products', 'payment', 'second-factor', 'https', 'development'], 'Not exactly the expected checks are required.');

foreach ($found as $id => $check) {
    $expect(is_bool($check['ok']) && trim($check['title']) !== '' && trim($check['detail']) !== '', "The check {$id} says nothing.");
    $expect($check['fix'] === null || (trim($check['fix']['label']) !== '' && str_starts_with($check['fix']['url'], admin_url())), "The check {$id} points somewhere outside the administration.");
}

// What a local site lacks for opening, by design of its setup (tools/dev/shop-settings.php,
// tools/dev/setup-wordpress.sh) – each named in the check's finding.
$lacking = [
    'legal-pages' => '„Impressum“',
    'company' => 'Straße',
    'bank-details' => 'Beispiel',
    'shipping' => 'Standardversand (Beispielpreis)',
    'delivery-time' => '3–5 Werktage (Beispiel)',
    'example-products' => 'Beispielprodukte',
    'payment' => 'Live-Schlüssel',
    'https' => 'https://',
    'development' => 'stiqon-dev-login.php',
    'search-engines' => 'nicht aufzunehmen',
    'updates' => 'AUTOMATIC_UPDATER_DISABLED',
];

foreach ($lacking as $id => $named) {
    $expect(! ($found[$id]['ok'] ?? true) && str_contains($found[$id]['detail'] ?? '', $named), "On a local site the check {$id} is met, or does not name \"{$named}\": ".($found[$id]['detail'] ?? 'missing').'.');
}

$expect($found['privacy']['ok'] ?? false, 'The privacy defaults of the plugin are reported as changed: '.($found['privacy']['detail'] ?? 'missing').'.');
// A local site writes its error log to wp-content/debug.log (WP_DEBUG_LOG = true): on a server, anybody
// could download it.
$expect(str_contains($found['development']['detail'] ?? '', 'Fehlerprotokoll') && str_contains($found['development']['detail'] ?? '', 'wp-content/debug.log'), 'An error log inside the web directory is not named: '.($found['development']['detail'] ?? 'missing').'.');
$expect(! Texts::canOpen(array_values($found)), 'A site full of examples could be opened.');
$expect(has_action('admin_post_'.Page::OPEN, [Page::class, 'open']) !== false && has_action('admin_menu', [Page::class, 'menu']) !== false, 'The page or its button is not wired up.');

// Put right, a check turns green – and an example anywhere turns it back.
$saved = [];

$set = static function (string $option, mixed $value) use (&$saved): void {
    if (! array_key_exists($option, $saved)) {
        $saved[$option] = get_option($option, null);
    }

    update_option($option, $value);
};

$set('woocommerce_store_address', 'Hauptstraße 5');
$set('woocommerce_store_city', 'Berlin');
$set('woocommerce_store_postcode', '10115');
$set('woocommerce_email_from_address', 'bestellung@stiqon.de');
$set('admin_email', 'inhaber@stiqon.de');
$set('woocommerce_bacs_accounts', [['account_name' => 'Stiqon GmbH', 'account_number' => '', 'bank_name' => 'Commerzbank', 'sort_code' => '', 'iban' => 'DE89 3704 0044 0532 0130 00', 'bic' => 'COBADEFFXXX']]);
$set('blog_public', '1');

$found = $checks();
$expect($found['company']['ok'], 'Real company details are not accepted: '.$found['company']['detail']);
$expect($found['bank-details']['ok'], 'A real bank account is not accepted: '.$found['bank-details']['detail']);
$expect($found['search-engines']['ok'], 'Allowing search engines does not count.');

$set('woocommerce_store_city', 'Beispielstadt');
$set('woocommerce_bacs_accounts', [['account_name' => 'Stiqon GmbH', 'bank_name' => 'Commerzbank', 'iban' => '', 'bic' => 'COBADEFFXXX']]);

$found = $checks();
$expect(! $found['company']['ok'] && str_contains($found['company']['detail'], 'Ort'), 'An example city among real details is not noticed.');
$expect(! $found['bank-details']['ok'], 'An account without IBAN is accepted.');

// Every account that may do more than a customer, without a second factor, is named.
$login = 'golive-'.strtolower(wp_generate_password(8, false, false));
$id = wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(24), 'user_email' => $login.'@example.com', 'role' => 'shop_manager']);

if (is_wp_error($id)) {
    WP_CLI::error('Could not create a shop manager: '.$id->get_error_message());
}

$found = $checks();
$expect(! $found['second-factor']['ok'] && str_contains($found['second-factor']['detail'], $login), 'A shop manager without a second factor is not named.');
wp_delete_user($id);

// The delivery time as Germanized's own settings page stores it: by its slug.
$term = wp_insert_term('2–4 Werktage '.strtolower(wp_generate_password(5, false, false)), 'product_delivery_time');

if (! is_wp_error($term)) {
    $set('woocommerce_gzd_default_delivery_time', get_term($term['term_id'], 'product_delivery_time')->slug);
    $expect($checks()['delivery-time']['ok'], 'A delivery time stored by its slug, as Germanized does, is not found: '.$checks()['delivery-time']['detail']);
    $set('woocommerce_gzd_default_delivery_time', (string) $term['term_id']);
    $expect($checks()['delivery-time']['ok'], 'A delivery time stored by its id, as older installations have it, is not found.');
    wp_delete_term($term['term_id'], 'product_delivery_time');
}

// The imprint Germanized's wizard creates holds nothing but its notice on dispute resolution: no
// text yet. A page behind a password is no public page.
$imprint = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Impressum (Prüfung)', 'post_content' => "\n[gzd_complaints]"]);
$pointImprint = static fn (): int => $imprint;
add_filter('woocommerce_get_imprint_page_id', $pointImprint);
$expect(str_contains($checks()['legal-pages']['detail'], 'Platzhalter') && str_contains($checks()['legal-pages']['detail'], '„Impressum“'), 'The imprint Germanized\'s wizard creates counts as a written text.');
wp_update_post(['ID' => $imprint, 'post_content' => '<p>Stiqon GmbH, Hauptstraße 5, 10115 Berlin</p>', 'post_password' => 'geheim']);
$expect(str_contains($checks()['legal-pages']['detail'], 'hinter einem Passwort') && str_contains($checks()['legal-pages']['detail'], '„Impressum“'), 'An imprint behind a password counts as public.');
remove_filter('woocommerce_get_imprint_page_id', $pointImprint);
wp_delete_post($imprint, true);

// Opening the shop: only for whoever runs it, only from the page's form, only when every
// required point is met – and then it opens.
$dying = static fn (): Closure => static function (mixed $message): never {
    throw new RuntimeException(is_string($message) ? $message : 'wp_die');
};
add_filter('wp_die_handler', $dying);
$refused = static function (callable $attempt): bool {
    try {
        $attempt();

        return false;
    } catch (RuntimeException) {
        return true;
    }
};

[$subscriberId, $managerId] = array_map(static function (string $role): int {
    $login = 'golive-'.$role.'-'.strtolower(wp_generate_password(6, false, false));

    return (int) wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(24), 'user_email' => $login.'@example.com', 'role' => $role]);
}, ['subscriber', 'shop_manager']);

wp_set_current_user($subscriberId);
$_REQUEST['_wpnonce'] = wp_create_nonce(Page::OPEN);
$expect($refused([Page::class, 'guard']), 'An account that does not run the shop may open it.');

wp_set_current_user($managerId);
unset($_REQUEST['_wpnonce']);
$expect($refused([Page::class, 'guard']), 'The shop opens from a request that did not come from the page\'s form.');
$_REQUEST['_wpnonce'] = wp_create_nonce(Page::OPEN);
$expect(! $refused([Page::class, 'guard']), 'A shop manager is turned away from the page\'s own form.');

// A shop manager sees where to put things right – and where only an administrator can.
ob_start();
Page::render();
$page = (string) ob_get_clean();
$expect(str_contains($page, 'nur für Administratoren') && ! str_contains($page, 'options-general.php') && str_contains($page, 'page=wc-settings'), 'The page links a shop manager to administration pages they may not open.');

$set('woocommerce_coming_soon', 'yes');
$expect(! Page::openIfReady() && get_option('woocommerce_coming_soon') === 'yes', 'A shop with required points open is opened.');

$met = static fn (array $checks): array => array_map(static fn (array $check): array => ['ok' => true] + $check, $checks);
add_filter('stiqon_launch_checks', $met);
$expect(Page::openIfReady() && get_option('woocommerce_coming_soon') === 'no', 'A shop with every required point met is not opened.');
remove_filter('stiqon_launch_checks', $met);

remove_filter('wp_die_handler', $dying);
unset($_REQUEST['_wpnonce']);
wp_set_current_user(0);
wp_delete_user($subscriberId);
wp_delete_user($managerId);

foreach ($saved as $option => $value) {
    if ($value === null) {
        delete_option($option);
    } else {
        update_option($option, $value);
    }
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('The check before opening finds what is missing and turns green where it is put right.');
