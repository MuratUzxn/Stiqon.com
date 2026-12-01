<?php
/**
 * The check before opening (Administration → Stiqon → Go-Live-Prüfung) inside
 * the local installation: a site with the local setup's example values is not
 * ready to open and says why; what is put right turns green, an example put
 * back turns it red again.
 *
 *   tools/dev/wp.sh eval-file tests/integration/launch.php
 */

use Stiqon\Shop\Content\Designs;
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

$expect(array_keys($found) === ['legal-pages', 'company', 'bank-details', 'shipping', 'delivery-time', 'example-products', 'example-designs', 'payment', 'second-factor', 'https', 'development', 'search-engines', 'updates', 'php', 'cron', 'privacy'], 'The checks are not the expected ones, in that order: '.implode(', ', array_keys($found)).'.');
$expect(array_keys(array_filter($found, static fn (array $check): bool => $check['required'])) === ['legal-pages', 'company', 'bank-details', 'shipping', 'delivery-time', 'example-products', 'example-designs', 'payment', 'second-factor', 'https', 'development'], 'Not exactly the expected checks are required.');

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
    'example-designs' => 'Beispieldesigns',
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

$set('woocommerce_store_city', 'Musterstadt');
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

// An example design counts while it is published with the setup's mark: put back into
// draft, as the check asks, it no longer keeps the shop from opening, nor does a design
// of the shop's own. The finding begins with the number ("Es sind keine …" reads as 0).
$designs = static fn (): int => (int) ($checks()['example-designs']['detail'] ?? '');
$published = $designs();
$probe = wp_insert_post(['post_type' => Designs::TYPE, 'post_status' => 'draft', 'post_title' => 'Go-Live-Probe', 'meta_input' => ['_stiqon_example' => '1']], true);

if (is_wp_error($probe)) {
    WP_CLI::error('Could not create a design: '.$probe->get_error_message());
}

$counted = ['draft' => $designs()];
wp_publish_post($probe);
$counted['published'] = $designs();
delete_post_meta($probe, '_stiqon_example');
$counted['own'] = $designs();
wp_delete_post($probe, true);

$expect($counted === ['draft' => $published, 'published' => $published + 1, 'own' => $published], "Example designs are not counted while published only (before: {$published}): ".wp_json_encode($counted).'.');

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
