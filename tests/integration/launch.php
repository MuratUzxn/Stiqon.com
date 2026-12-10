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
use Stiqon\Shop\Legal\PrivacyNotes;

require_once ABSPATH.'wp-admin/includes/user.php';

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

$checks = static fn (): array => array_column(Checks::all(), null, 'id');
$found = $checks();

$expect(array_keys($found) === ['legal-pages', 'company', 'bank-details', 'shipping', 'delivery-time', 'example-products', 'payment', 'second-factor', 'https', 'development', 'search-engines', 'robots-file', 'permalinks', 'sample-content', 'updates', 'php', 'cron', 'privacy'], 'The checks are not the expected ones, in that order: '.implode(', ', array_keys($found)).'.');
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
    'sample-content' => '„Hello world!“',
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

// WordPress' own template for a privacy policy – drafted by every new installation, taken over by
// Germanized's wizard – is no written text, published or not.
require_once ABSPATH.'wp-admin/includes/class-wp-privacy-policy-content.php';
$template = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Datenschutzerklärung (Prüfung)', 'post_content' => WP_Privacy_Policy_Content::get_default_content()]);
$pointPrivacy = static fn (): int => $template;
add_filter('woocommerce_get_data_security_page_id', $pointPrivacy);
$expect(str_contains($checks()['legal-pages']['detail'], 'Platzhalter') && str_contains($checks()['legal-pages']['detail'], '„Datenschutzerklärung“'), 'WordPress\' template for a privacy policy counts as a written text.');
remove_filter('woocommerce_get_data_security_page_id', $pointPrivacy);
wp_delete_post($template, true);

// A text kept in a synced pattern is the page's text: the page holds only the reference to it.
$pattern = wp_insert_post(['post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => 'Impressum (Muster der Prüfung)', 'post_content' => "<!-- wp:paragraph -->\n<p>Stiqon GmbH, Hauptstraße 5, 10115 Berlin</p>\n<!-- /wp:paragraph -->"]);
$referring = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Impressum (Prüfung)', 'post_content' => '<!-- wp:block {"ref":'.$pattern.'} /-->']);
$pointImprint = static fn (): int => $referring;
add_filter('woocommerce_get_imprint_page_id', $pointImprint);
$expect(! str_contains($checks()['legal-pages']['detail'], '„Impressum“'), 'An imprint kept in a synced pattern counts as a placeholder: '.$checks()['legal-pages']['detail']);
remove_filter('woocommerce_get_imprint_page_id', $pointImprint);
wp_delete_post($referring, true);
wp_delete_post($pattern, true);

// Error logs a visitor could download, as WordPress reads WP_DEBUG_LOG: a relative path – "false"
// included – lands in the installation; a log left behind counts while WP_DEBUG is off.
// (A local site's own wp-content/debug.log may be among them as well: it is one.)
$expect((Checks::publicErrorLogs('false', true)[ABSPATH.'false'] ?? null) === true, 'WP_DEBUG_LOG = "false" is not read as the file WordPress writes in the installation.');
// The administration's requests run in wp-admin: a relative log is written there too.
$expect((Checks::publicErrorLogs('false', true)[ABSPATH.'wp-admin/false'] ?? null) === true, 'A relative WP_DEBUG_LOG is not looked for in wp-admin, where the administration writes it.');
// A log one level above the installation lies outside the web, however the path is written.
$above = ABSPATH.'../stiqon-aussen-'.wp_generate_password(6, false, false).'/debug.log';
$expect(array_filter(array_keys(Checks::publicErrorLogs($above, true)), static fn (string $path): bool => str_contains($path, 'stiqon-aussen-')) === [], 'A log above the installation, written with "..", counts as one in the web.');
$expect((Checks::publicErrorLogs('logs/debug.log', true)[ABSPATH.'logs/debug.log'] ?? null) === true, 'A relative WP_DEBUG_LOG is not read as a file in the installation.');
$expect((Checks::publicErrorLogs(true, true)[WP_CONTENT_DIR.'/debug.log'] ?? null) === true && (Checks::publicErrorLogs('1', true)[WP_CONTENT_DIR.'/debug.log'] ?? null) === true, 'WP_DEBUG_LOG = true or "1" is not read as wp-content/debug.log.');
$outside = '/var/log/php/stiqon-'.wp_generate_password(6, false, false).'.log';
$expect(! array_key_exists($outside, Checks::publicErrorLogs($outside, true)), 'A log outside the web counts as one that can be downloaded.');
$leftover = WP_CONTENT_DIR.'/stiqon-pruefung-'.strtolower(wp_generate_password(6, false, false)).'.log';
file_put_contents($leftover, "PHP Notice: Prüfung\n");
$expect((Checks::publicErrorLogs($leftover, false)[$leftover] ?? null) === false, 'A log left behind in wp-content is not noticed while WP_DEBUG is off.');
unlink($leftover);

// WP_DEBUG_LOG = "0" writes nothing – WordPress reads it as no log at all.
$expect(array_filter(array_keys(Checks::publicErrorLogs('0', true)), static fn (string $path): bool => str_ends_with($path, '/0')) === [], 'WP_DEBUG_LOG = "0" counts as a log WordPress writes.');
// Nor does "syslog": PHP sends the errors to the system's logger then, into no file.
$expect(array_filter(array_keys(Checks::publicErrorLogs('syslog', true)), static fn (string $path): bool => str_ends_with($path, '/syslog')) === [], 'WP_DEBUG_LOG = "syslog" counts as a file WordPress writes.');

// A relative log the administration left behind in wp-admin, while WP_DEBUG is off.
$name = 'stiqon-pruefung-'.strtolower(wp_generate_password(6, false, false)).'.log';
file_put_contents(ABSPATH.'wp-admin/'.$name, "PHP Notice: Prüfung\n");
$expect((Checks::publicErrorLogs($name, false)[ABSPATH.'wp-admin/'.$name] ?? null) === false, 'A relative log left behind in wp-admin is not noticed while WP_DEBUG is off.');
unlink(ABSPATH.'wp-admin/'.$name);

// ".." where the folders exist: back into the installation is in the web, out of it is not.
$inside = ABSPATH.'wp-content/../'.$name;
$expect(array_key_exists($inside, Checks::publicErrorLogs($inside, true)), 'A log in the installation, written with "..", does not count as one in the web.');
$outside = ABSPATH.'../stiqon-aussen-'.$name;
$expect(! array_key_exists($outside, Checks::publicErrorLogs($outside, true)), 'A log beside the installation, written with "..", counts as one in the web.');

// What the checks below make in the file system goes again, whatever they found – and whatever of it was
// made where making the rest failed. Given innermost first.
$tidy = static function (array $paths): void {
    foreach ($paths as $path) {
        if (is_link($path) || is_file($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            rmdir($path);
        }
    }
};

// A folder in the web that is a link to a folder elsewhere (a shared folder of a deployment): what lies in
// it is served, however its path is written – but ".." after the link leads where the system takes it.
$outer = sys_get_temp_dir().'/stiqon-ziel-'.strtolower(wp_generate_password(6, false, false));
$target = $outer.'/innen';
$link = WP_CONTENT_DIR.'/stiqon-link-'.strtolower(wp_generate_password(6, false, false));

if (mkdir($target, 0777, true) && symlink($target, $link)) {
    $expect(array_key_exists($link.'/debug.log', Checks::publicErrorLogs($link.'/debug.log', true)), 'A log in a linked folder inside wp-content, written through the link, is not counted as one in the web.');
    $expect(array_key_exists($target.'/debug.log', Checks::publicErrorLogs($target.'/debug.log', true)), 'A log in a folder linked into wp-content, written by where it lies, is not counted as one in the web.');
    $expect(! array_key_exists($link.'/../aussen.log', Checks::publicErrorLogs($link.'/../aussen.log', true)), 'A log beside the target of a link, written with ".." after the link, counts as one in the web.');
    // Also where the folder after ".." is not there yet: the system takes the path beside the target.
    $expect(! array_key_exists($link.'/../fehlt/debug.log', Checks::publicErrorLogs($link.'/../fehlt/debug.log', true)), 'A log in a folder not made yet beside the target of a link, written with ".." after the link, counts as one in the web.');
} else {
    $problems[] = 'Could not make a linked folder in wp-content for the check of error logs.';
}

$tidy([$link, $target, $outer]);

// WordPress in a folder of its own (WordPress at …/<folder>, the site one level up): the shop's
// requests run in the site's root, where a relative log lands too.
$folder = basename(untrailingslashit(ABSPATH));
$ownFolder = static fn (): string => untrailingslashit(home_url()).'/'.$folder;
add_filter('pre_option_siteurl', $ownFolder);
$expect((Checks::publicErrorLogs($name, true)[trailingslashit(dirname(untrailingslashit(ABSPATH))).$name] ?? null) === true, 'With WordPress in a folder of its own, a relative log is not looked for in the site\'s root.');
remove_filter('pre_option_siteurl', $ownFolder);

// Links on the way: written through a link two folders deep in wp-content, a log is served through it;
// written through a link from outside into wp-content, it lies in the web. A log file that is itself a link
// out of the web is served through it – reached with ".." or through a link from outside as well – and one
// outside that links into the web has what is written land there. A ".." after a real folder inside a
// linked one leads where it is written; a log that is a link to /dev/null is no file anybody can download.
$outer = sys_get_temp_dir().'/stiqon-wege-'.strtolower(wp_generate_password(6, false, false));
$deep = WP_CONTENT_DIR.'/stiqon-tief-'.strtolower(wp_generate_password(6, false, false));
$entrance = $outer.'/eingang';
$fileLink = 'stiqon-dateilink-'.strtolower(wp_generate_password(6, false, false)).'.log';
$landing = WP_CONTENT_DIR.'/stiqon-landung-'.strtolower(wp_generate_password(6, false, false)).'.log';
$nothing = ABSPATH.'stiqon-nichts-'.strtolower(wp_generate_password(6, false, false)).'.log';
$made = [$outer, $outer.'/ziel', $outer.'/ziel/protokolle', $deep, $deep.'/aussen', $entrance, $outer.'/ziel/geheim.log', ABSPATH.$fileLink, WP_CONTENT_DIR.'/'.$fileLink, $landing, $outer.'/zeiger.log', $nothing];

if (mkdir($outer.'/ziel', 0777, true) && mkdir($deep) && symlink($outer.'/ziel', $deep.'/aussen') && symlink(WP_CONTENT_DIR, $entrance)
    && touch($outer.'/ziel/geheim.log') && symlink($outer.'/ziel/geheim.log', ABSPATH.$fileLink) && symlink($outer.'/ziel/geheim.log', WP_CONTENT_DIR.'/'.$fileLink)
    && touch($landing) && symlink($landing, $outer.'/zeiger.log') && mkdir($outer.'/ziel/protokolle') && symlink('/dev/null', $nothing)) {
    $expect(array_key_exists($deep.'/aussen/debug.log', Checks::publicErrorLogs($deep.'/aussen/debug.log', true)), 'A log written through a link two folders deep in wp-content is not counted as one in the web.');
    $expect(array_key_exists($entrance.'/debug.log', Checks::publicErrorLogs($entrance.'/debug.log', true)), 'A log written through a link from outside into wp-content is not counted as one in the web.');
    $expect(array_key_exists(ABSPATH.'wp-content/../'.$fileLink, Checks::publicErrorLogs(ABSPATH.'wp-content/../'.$fileLink, true)), 'A log file that is a link out of the web, written with "..", does not count as one in the web.');
    $expect(array_key_exists($entrance.'/'.$fileLink, Checks::publicErrorLogs($entrance.'/'.$fileLink, true)), 'A log file that is a link out of the web, written through a link from outside, does not count as one in the web.');
    $expect(array_key_exists($outer.'/zeiger.log', Checks::publicErrorLogs($outer.'/zeiger.log', true)), 'A log file outside the web that is a link into wp-content does not count as one in the web.');
    $expect(array_key_exists($deep.'/aussen/protokolle/../debug.log', Checks::publicErrorLogs($deep.'/aussen/protokolle/../debug.log', true)), 'A log written with ".." after a real folder inside a linked one does not count as one in the web.');
    $expect(! array_key_exists($nothing, Checks::publicErrorLogs($nothing, true)), 'A log that is a link to /dev/null counts as one that can be downloaded.');
} else {
    $problems[] = 'Could not make the links for the check of error logs on the way.';
}

$tidy(array_reverse($made));

// The web server's document root for a request: on the command line there is none, so the check is
// pointed at a request's variables for a moment. The site's index.php runs in the root of the matching
// alias or user folder where there is one (CONTEXT_DOCUMENT_ROOT), else in the document root; the
// server's own document root is served all the same – and the folder above the installation, where
// WordPress lives in a folder of its own, still counts beside them. A document root that is a link
// counts as written and where it leads.
$serverOf = new ReflectionProperty(Checks::class, 'server');
$roots = sys_get_temp_dir().'/stiqon-wurzeln-'.strtolower(wp_generate_password(6, false, false));
$left = "PHP Notice: Prüfung\n";

if (mkdir($roots.'/kontext', 0777, true) && mkdir($roots.'/server') && mkdir($roots.'/echt/unter', 0777, true) && mkdir($roots.'/anderswo') && symlink($roots.'/echt', $roots.'/verweis') && symlink($roots.'/anderswo', $roots.'/echt/unter/tiefer')) {
    foreach (['kontext', 'server'] as $folder) {
        file_put_contents($roots.'/'.$folder.'/'.$name, $left);
    }

    $serverOf->setValue(null, ['DOCUMENT_ROOT' => $roots.'/server']);
    $expect((Checks::publicErrorLogs($name, false)[$roots.'/server/'.$name] ?? null) === false, 'A relative log left behind in the document root of a request is not noticed.');

    $serverOf->setValue(null, ['DOCUMENT_ROOT' => $roots.'/server', 'CONTEXT_DOCUMENT_ROOT' => $roots.'/kontext']);
    $logs = Checks::publicErrorLogs($name, false);
    $expect(($logs[$roots.'/kontext/'.$name] ?? null) === false && ! isset($logs[$roots.'/server/'.$name]), 'A relative log is not looked for where an alias or user folder runs the site, or is looked for in the server\'s own root instead: '.implode(', ', array_keys($logs)));
    $expect(array_key_exists($roots.'/server/'.$name, Checks::publicErrorLogs($roots.'/server/'.$name, true)), 'A log in the server\'s own document root does not count as one in the web where an alias or user folder serves the site.');

    add_filter('pre_option_siteurl', $ownFolder);
    $expect((Checks::publicErrorLogs($name, true)[trailingslashit(dirname(untrailingslashit(ABSPATH))).$name] ?? null) === true, 'With WordPress in a folder of its own, a relative log is no longer looked for in the site\'s root once the request names a document root.');
    remove_filter('pre_option_siteurl', $ownFolder);

    $serverOf->setValue(null, ['DOCUMENT_ROOT' => $roots.'/verweis']);
    $expect(array_key_exists($roots.'/echt/debug.log', Checks::publicErrorLogs($roots.'/echt/debug.log', true)), 'A log in a document root that is a link, written by where it lies, does not count as one in the web.');
    $expect(array_key_exists($roots.'/verweis/unter/tiefer/debug.log', Checks::publicErrorLogs($roots.'/verweis/unter/tiefer/debug.log', true)), 'A log written through a document root that is a link, and through a link deeper in it, does not count as one in the web.');
} else {
    $problems[] = 'Could not make the folders for the check of document roots.';
}

$serverOf->setValue(null, null);
$tidy([$roots.'/kontext/'.$name, $roots.'/server/'.$name, $roots.'/kontext', $roots.'/server', $roots.'/echt/unter/tiefer', $roots.'/verweis', $roots.'/echt/unter', $roots.'/echt', $roots.'/anderswo', $roots]);

// A robots.txt at the root of the domain, read for Google and Bing: where the shop is the domain, a
// file in the installation stands in for the one WordPress writes, and one that keeps either out, or
// does not name the shop's sitemap, is reported – by its path. A robots.txt the site already has is
// left as it is: these checks need its place.
$robots = ABSPATH.'robots.txt';
$documentRoot = sys_get_temp_dir().'/stiqon-domain-'.strtolower(wp_generate_password(6, false, false));
$robotsCheck = static fn (): array => $checks()['robots-file'];
$sitemap = home_url('/wp-sitemap.xml');

if (file_exists($robots) || is_link($robots)) {
    $problems[] = "The installation has a robots.txt of its own ({$robots}): the checks of robots.txt were skipped and the file left as it is. Move it away and run again.";
} else {
    $expect($robotsCheck()['ok'], 'Without a robots.txt of its own, the site is reported to have one: '.$robotsCheck()['detail']);

    try {
        file_put_contents($robots, "User-agent: *\nDisallow: /\n");
        $expect(! $robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], $robots) && str_contains($robotsCheck()['detail'], 'verbietet Google und Bing, den Shop zu lesen'), 'A robots.txt in the installation that shuts search engines out goes unnoticed: '.$robotsCheck()['detail']);

        // Google and Bing follow the rules that name them – and those for "*" only where none do.
        file_put_contents($robots, "User-agent: Googlebot/2.1\nDisallow: /\n\nUser-agent: *\nDisallow:\n\nSitemap: {$sitemap}\n");
        $expect(! $robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], 'verbietet Google, den Shop zu lesen'), 'A robots.txt that shuts Google out by name goes unnoticed: '.$robotsCheck()['detail']);
        file_put_contents($robots, "User-agent: *\nDisallow: /\n\nUser-agent: Googlebot\nUser-agent: bingbot\nAllow: /\n\nSitemap: {$sitemap}\n");
        $expect($robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], 'Crawler ohne eigene Regeln sperrt sie aus'), 'A robots.txt that lets only Google and Bing in is not reported as such: '.$robotsCheck()['detail']);

        file_put_contents($robots, "User-agent: *\nDisallow: /wp-admin/\n");
        $expect(! $robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], 'nennt keine Sitemap'), 'A robots.txt without the sitemap goes unnoticed: '.$robotsCheck()['detail']);
        file_put_contents($robots, "User-agent: *\nDisallow: /wp-admin/\n\nSitemap: https://anderswo.example/sitemap.xml\n");
        $expect(! $robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], 'nennt nicht die Sitemap des Shops'), 'A robots.txt naming another site\'s sitemap goes unnoticed: '.$robotsCheck()['detail']);
        file_put_contents($robots, "User-agent: *\nDisallow: /wp-admin/\n\nSitemap: ".set_url_scheme($sitemap, 'https')."\n");
        $expect($robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], $robots) && ! str_contains($robotsCheck()['detail'], 'Crawler ohne eigene Regeln'), 'A robots.txt that lets search engines in and names the sitemap is reported: '.$robotsCheck()['detail']);
        unlink($robots);

        // The document root of the request is the domain's root.
        if (mkdir($documentRoot)) {
            $serverOf->setValue(null, ['DOCUMENT_ROOT' => $documentRoot]);
            file_put_contents($documentRoot.'/robots.txt', "User-agent: *\nDisallow: /\n");
            $expect(! $robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], $documentRoot.'/robots.txt'), 'A robots.txt in the document root of a request goes unnoticed: '.$robotsCheck()['detail']);
            unlink($documentRoot.'/robots.txt');
        } else {
            $problems[] = 'Could not make a document root for the check of robots.txt.';
        }

        // Where the shop is a folder of its domain, WordPress writes no robots.txt, and the one in the
        // installation is not the domain's: the document root's is – read for the shop's folder.
        $domain = untrailingslashit(home_url());
        $inFolder = static fn (): string => $domain.'/laden';
        add_filter('pre_option_home', $inFolder);

        try {
            $serverOf->setValue(null, null);
            file_put_contents($robots, "User-agent: *\nDisallow: /\n");
            $expect(! $robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], 'im Ordner /laden/') && str_contains($robotsCheck()['detail'], $domain.'/laden/wp-sitemap.xml') && ! str_contains($robotsCheck()['detail'], $robots), 'With the shop in a folder of its domain, the robots.txt that names its sitemap is not asked for, or the installation\'s counts as the domain\'s: '.$robotsCheck()['detail']);
            unlink($robots);

            if (is_dir($documentRoot)) {
                $serverOf->setValue(null, ['DOCUMENT_ROOT' => $documentRoot]);
                $expect(! $robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], 'auch keine'), 'With the shop in a folder of its domain, a domain without a robots.txt goes unnoticed: '.$robotsCheck()['detail']);
                file_put_contents($documentRoot.'/robots.txt', "User-agent: *\nDisallow: /laden/\n\nSitemap: {$domain}/laden/wp-sitemap.xml\n");
                $expect(! $robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], 'verbietet Google und Bing, den Shop zu lesen'), 'A robots.txt of the domain that shuts the shop\'s folder out goes unnoticed: '.$robotsCheck()['detail']);
                file_put_contents($documentRoot.'/robots.txt', "User-agent: *\nDisallow:\n\nSitemap: {$domain}/sitemap.xml\n");
                $expect(! $robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], 'nennt nicht die Sitemap des Shops'), 'A robots.txt of the domain naming the domain\'s sitemap only goes unnoticed: '.$robotsCheck()['detail']);
                file_put_contents($documentRoot.'/robots.txt', "User-agent: *\nDisallow: /\nAllow: /laden/\n\nSitemap: {$domain}/laden/wp-sitemap.xml\n");
                $expect($robotsCheck()['ok'] && str_contains($robotsCheck()['detail'], 'ist die robots.txt der Domain'), 'A robots.txt of the domain that lets the shop\'s folder in and names its sitemap is reported: '.$robotsCheck()['detail']);
            }
        } finally {
            remove_filter('pre_option_home', $inFolder);
        }
    } finally {
        $serverOf->setValue(null, null);
        $tidy([$robots, $documentRoot.'/robots.txt', $documentRoot]);
    }
}

// Readable addresses: WordPress' "plain" setting numbers them.
$plain = static fn (): string => '';
add_filter('pre_option_permalink_structure', $plain);
$expect(! $checks()['permalinks']['ok'] && str_contains($checks()['permalinks']['detail'], 'page_id'), 'Addresses made of numbers are not noticed.');
remove_filter('pre_option_permalink_structure', $plain);

// WordPress' sample post and page: once they are drafts, the recommendation is met – and a page that
// keeps the sample's address with a title of its own is no sample.
$samples = get_posts(['post_type' => ['post', 'page'], 'post_status' => 'publish', 'post_name__in' => ['hello-world', 'sample-page'], 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC']);
$expect(count($samples) === 2 && str_contains($found['sample-content']['detail'], '„Sample Page“'), 'The local site\'s sample page is not named: '.$found['sample-content']['detail']);

try {
    foreach ($samples as $sample) {
        wp_update_post(['ID' => $sample->ID, 'post_status' => 'draft']);
    }

    $expect($checks()['sample-content']['ok'], 'WordPress\' samples as drafts still count as published: '.$checks()['sample-content']['detail']);

    if ($samples !== []) {
        wp_update_post(['ID' => $samples[0]->ID, 'post_status' => 'publish', 'post_title' => 'Über uns (Prüfung)']);
        $expect($checks()['sample-content']['ok'], 'A page with the address of a sample and a title of its own counts as a sample.');
    }
} finally {
    foreach ($samples as $sample) {
        wp_update_post(['ID' => $sample->ID, 'post_status' => $sample->post_status, 'post_title' => $sample->post_title]);
    }
}

// In the administration, WordPress speaks the account's language. A sample written in the site's
// language is found all the same – also by an account that reads English.
require_once ABSPATH.'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH.'wp-admin/includes/screen.php';

$reader = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID'])[0] ?? null;

if ($reader instanceof WP_User) {
    $before = get_current_user_id();
    $language = (string) get_user_meta($reader->ID, 'locale', true);
    $german = 0;

    try {
        $german = (int) wp_insert_post(['post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Hallo Welt!', 'post_name' => 'hallo-welt', 'post_content' => 'Willkommen bei WordPress. (Prüfung)']);
        wp_set_current_user($reader->ID);
        update_user_meta($reader->ID, 'locale', 'en_US');
        $GLOBALS['current_screen'] = WP_Screen::get('dashboard');
        load_default_textdomain();
        $expect(get_locale() !== 'en_US' && determine_locale() === 'en_US', 'The account of the check of samples does not read English in the administration of a site in another language.');
        $expect(str_contains($checks()['sample-content']['detail'], '„Hallo Welt!“'), 'WordPress\' sample post in the site\'s language goes unnoticed by an account that reads English: '.$checks()['sample-content']['detail']);
    } finally {
        unset($GLOBALS['current_screen']);
        $language === '' ? delete_user_meta($reader->ID, 'locale') : update_user_meta($reader->ID, 'locale', $language);
        wp_set_current_user($before);
        load_default_textdomain();

        if ($german > 0) {
            wp_delete_post($german, true);
        }
    }
} else {
    $problems[] = 'No administrator for the check of samples in the site\'s language.';
}

// What a filter of the checks hands back: forgetting to return the list changes nothing; a broken
// point is an open required one; without any required point the shop does not open.
$unfiltered = count(Checks::all());
$nothing = static function (array $checks): void {
};
add_filter('stiqon_launch_checks', $nothing);
$expect(count(Checks::all()) === $unfiltered && ! Checks::ready(Checks::all()), 'A filter that returns nothing empties the checks – and lets the shop open.');
remove_filter('stiqon_launch_checks', $nothing);
$broken = static fn (): array => [['id' => 'kaputt'], 'kein Punkt'];
add_filter('stiqon_launch_checks', $broken);
$expect(count(Checks::all()) === 1 && Checks::all()[0]['required'] && ! Checks::all()[0]['ok'] && ! Checks::ready(Checks::all()), 'A point that does not say it is met counts as met.');
remove_filter('stiqon_launch_checks', $broken);
$none = static fn (): array => [];
add_filter('stiqon_launch_checks', $none);
$expect(! Checks::ready(Checks::all()), 'Without any required point the shop counts as ready.');
remove_filter('stiqon_launch_checks', $none);

// The updates recommendation reads WordPress' own switches – here the one for its security releases.
$on = static fn (): bool => false;
add_filter('automatic_updater_disabled', $on);
$expect($checks()['updates']['ok'], 'With automatic updates switched on, the recommendation says they are off: '.$checks()['updates']['detail']);
add_filter('allow_minor_auto_core_updates', '__return_false');
$expect(! $checks()['updates']['ok'], 'A plugin that holds back WordPress\' security releases goes unnoticed.');
remove_filter('allow_minor_auto_core_updates', '__return_false');
remove_filter('automatic_updater_disabled', $on);
$expect(str_contains($checks()['delivery-time']['fix']['url'] ?? '', 'section=delivery_times'), 'The delivery time\'s link does not lead to the section where it is set.');

// The registration: Germanized's own privacy checkbox replaces the note only where it is placed.
if (class_exists('WC_GZD_Legal_Checkbox_Manager')) {
    $privacyBox = WC_GZD_Legal_Checkbox_Manager::instance()->get_checkbox('privacy');
    $was = [$privacyBox->is_enabled(), $privacyBox->get_locations()];
    $noteAtRegistration = static function (bool $enabled, array $locations) use ($privacyBox): bool {
        $privacyBox->set_is_enabled($enabled);
        $privacyBox->set_locations($locations);
        remove_action('woocommerce_register_form', 'wc_registration_privacy_policy_text', 20);
        PrivacyNotes::restore();

        return has_action('woocommerce_register_form', 'wc_registration_privacy_policy_text') !== false;
    };

    $expect($noteAtRegistration(false, ['register']), 'Without Germanized\'s checkbox the registration has no note on personal data.');
    $expect(! $noteAtRegistration(true, ['register']), 'With Germanized\'s checkbox at the registration, the note stands there twice.');
    $expect($noteAtRegistration(true, ['checkout']), 'Germanized\'s checkbox switched on for the checkout only leaves the registration without a note.');
    $noteAtRegistration(...$was);
}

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
// Refused a moment ago, every point met since: the page no longer says it was refused.
$_GET['stiqon-opened'] = 'refused';
ob_start();
Page::render();
$page = (string) ob_get_clean();
unset($_GET['stiqon-opened']);
$expect(! str_contains($page, 'noch nicht eröffnet') && str_contains($page, 'Alle Pflichtpunkte sind erfüllt'), 'Once every point is met, the page still says that opening was refused.');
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
