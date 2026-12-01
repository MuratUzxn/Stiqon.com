<?php
/**
 * What the shop closes, and the second factor for everyone who runs it (W5):
 * checked inside the installation. The browser tests (tests/e2e/security.spec.js)
 * go the ways a person would; this checks the parts no page shows.
 *
 *   tools/dev/wp.sh eval-file tests/integration/security.php <two-factor version>
 */

use Stiqon\Shop\Security\Attempts;
use Stiqon\Shop\Security\Hardening;
use Stiqon\Shop\Security\LoginThrottle;
use Stiqon\Shop\Security\TwoFactorRequired;

require_once ABSPATH.'wp-admin/includes/plugin.php';
require_once ABSPATH.'wp-admin/includes/user.php';

[$twoFactorVersion] = array_pad($args, 1, '?');

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

// Accounts made for these checks, removed at the end.
$accounts = [];

$account = static function (string $role) use (&$accounts): array {
    $login = 'sicherheit-'.str_replace('_', '-', $role).'-'.strtolower(wp_generate_password(8, false, false));
    $password = wp_generate_password(24, false, false);
    $id = wp_insert_user(['user_login' => $login, 'user_pass' => $password, 'user_email' => $login.'@example.com', 'role' => $role]);

    if (is_wp_error($id)) {
        WP_CLI::error("Could not create an account with the role {$role}: ".$id->get_error_message());
    }

    $accounts[] = $id;

    return [new WP_User($id), $password];
};

// --- Two Factor, and who has to use it -------------------------------------------

$file = WP_PLUGIN_DIR.'/two-factor/two-factor.php';

$expect(is_plugin_active('two-factor/two-factor.php') && TwoFactorRequired::available(), 'Two Factor is not active.');
$expect(is_file($file) && get_plugin_data($file, false, false)['Version'] === $twoFactorVersion, "Two Factor is not the pinned version {$twoFactorVersion}.");

if (TwoFactorRequired::available()) {
    $methods = Two_Factor_Core::get_providers();

    // WP_DEBUG is on in this installation: the very condition under which Two Factor offers its
    // test method, which lets anybody in at the press of a button.
    $expect(WP_DEBUG && ! array_key_exists('Two_Factor_Dummy', $methods), 'Two Factor offers its test method, which is no second factor at all.');
    $expect(array_key_exists('Two_Factor_Totp', $methods) && array_key_exists('Two_Factor_Backup_Codes', $methods), 'Two Factor does not offer the authenticator app and backup codes.');

    foreach (['administrator', 'shop_manager', 'editor', 'author', 'contributor'] as $role) {
        [$user] = $account($role);

        $expect(TwoFactorRequired::required($user) && TwoFactorRequired::outstanding($user), "An account with the role {$role} is not asked to set up a second factor.");
    }

    foreach (['customer', 'subscriber'] as $role) {
        [$user] = $account($role);

        $expect(! TwoFactorRequired::required($user) && ! TwoFactorRequired::outstanding($user), "An account with the role {$role} is asked for a second factor.");
    }

    // Once the app is set up, nothing more is asked of the account here – Two Factor takes over.
    [$manager] = $account('shop_manager');
    Two_Factor_Totp::get_instance()->set_user_totp_key($manager->ID, Two_Factor_Totp::generate_key());
    Two_Factor_Core::enable_provider_for_user($manager->ID, 'Two_Factor_Totp');

    $expect(Two_Factor_Core::is_user_using_two_factor($manager->ID) && ! TwoFactorRequired::outstanding($manager), 'An account with the authenticator app set up is still asked to set up a second factor.');

    // The first second factor ends the account's other sessions: a password stolen before the
    // setup must not keep its cookie. A further method changes nothing about the sessions.
    [$staff] = $account('editor');
    $sessions = WP_Session_Tokens::get_instance($staff->ID);
    $sessions->create(time() + HOUR_IN_SECONDS);
    $sessions->create(time() + HOUR_IN_SECONDS);
    Two_Factor_Core::enable_provider_for_user($staff->ID, 'Two_Factor_Email');
    $expect($sessions->get_all() === [], 'Sessions from before the first second factor stay valid: '.count($sessions->get_all()).' left.');

    $sessions->create(time() + HOUR_IN_SECONDS);
    Two_Factor_Totp::get_instance()->set_user_totp_key($staff->ID, Two_Factor_Totp::generate_key());
    Two_Factor_Core::enable_provider_for_user($staff->ID, 'Two_Factor_Totp');
    $expect(count($sessions->get_all()) === 1, 'Adding a second method ends sessions that went through the first.');

    // The local site's own administrator alone logs in without one (tools/dev/mu-plugins/stiqon-dev-login.php).
    $exempt = get_users(['meta_key' => 'stiqon_dev_without_second_factor', 'fields' => 'all']);

    $expect(count($exempt) === 1 && in_array('administrator', $exempt[0]->roles, true), 'Not exactly the site\'s administrator is spared the second factor here: '.implode(', ', wp_list_pluck($exempt, 'user_login')).'.');
    $expect($exempt !== [] && ! TwoFactorRequired::required($exempt[0]), 'The local site\'s own administrator would have to set up a second factor: the browser tests log in as it.');
}

// --- Doors that are closed -------------------------------------------------------

$expect(apply_filters('xmlrpc_enabled', true) === false, 'XML-RPC is switched on.');
$expect(apply_filters('xmlrpc_methods', ['pingback.ping' => 'this:pingback_ping', 'wp.getUsersBlogs' => 'this:wp_getUsersBlogs']) === [], 'XML-RPC still offers methods, pingbacks among them.');
$expect(! wp_is_application_passwords_available(), 'Application passwords are available: logins for programs that skip the second factor.');
// Trackbacks: none is taken. WordPress refuses them by itself only outside production (since 7.1),
// so a local site cannot show it: on a live one it takes them for any post whose pings are open,
// as its first post has them.
$expect(apply_filters('pings_open', true, 1) === false, 'Trackbacks are taken for a post whose pings are open.');

// WordPress' configuration here forbids the file editor as well (DISALLOW_FILE_EDIT): what is
// checked is the plugin's own refusal, which holds where nobody set that.
foreach (['edit_files', 'edit_plugins', 'edit_themes'] as $capability) {
    $expect(in_array('do_not_allow', (array) apply_filters('map_meta_cap', [$capability], $capability, 1, []), true), "The file editor is not closed: \"{$capability}\" is allowed.");
}

// Author pages, by name and by number, feeds and trackbacks are pages that are not there.
// An empty rest_route is no REST request (WordPress serves REST only for one that is not
// empty) and must not open them again: /?author=1&rest_route= forwarded to the author's name.
foreach ([['author' => '1'], ['author_name' => 'admin'], ['feed' => 'feed'], ['feed' => 'rss2', 'post_type' => 'product'], ['tb' => '1'], ['pagename' => 'sticker', 'tb' => '1'], ['author' => '1', 'rest_route' => ''], ['feed' => 'rss2', 'rest_route' => ''], ['tb' => '1', 'rest_route' => '']] as $asked) {
    $vars = apply_filters('request', $asked);

    $expect(($vars['error'] ?? '') === '404' && ! isset($vars['author']) && ! isset($vars['author_name']) && ! isset($vars['feed']) && ! isset($vars['tb']), 'A request for '.http_build_query($asked).' is not answered as a page that is not there.');
}

// Such a request forwards nowhere. wp-trackback.php, which WordPress answers at its own address
// too, takes the request as a missing page and still forwards to the post it names by number.
// (Asked directly: WP-CLI warns about every redirect that passes WordPress' filter.)
$expect(has_filter('wp_redirect', [Hardening::class, 'stayMissing']) !== false && Hardening::stayMissing(home_url('/sticker/')) === false, 'A trackback, a feed or an author page forwards to another address.');

// The same variables in the REST interface are its own business, and pages are pages – also with
// an empty "tb", which WordPress does not take for a trackback.
$rest = apply_filters('request', ['rest_route' => '/wp/v2/pages', 'author' => '1']);
$expect(($rest['author'] ?? '') === '1' && ! isset($rest['error']), 'A REST request with "author" is turned into a missing page.');

foreach ([['pagename' => 'sticker'], ['pagename' => 'sticker', 'tb' => '']] as $asked) {
    $page = apply_filters('request', $asked);
    $expect(($page['pagename'] ?? '') === 'sticker' && ! isset($page['error']), 'An ordinary page is turned into a missing one: '.http_build_query($asked).'.');
}

$expect(apply_filters('wp_sitemaps_add_provider', 'provider', 'users') === false, 'WordPress\' sitemap lists the accounts.');
$expect(apply_filters('wp_sitemaps_add_provider', 'provider', 'posts') === 'provider', 'WordPress\' sitemap loses its pages and products.');

$embed = get_oembed_response_data(get_page_by_path('sticker'), 600);
$expect(is_array($embed) && isset($embed['title']) && ! isset($embed['author_name']) && ! isset($embed['author_url']), 'An embed (oEmbed) names the author of the page.');

// The accounts behind the shop, by REST: for its staff only, however the route is spelt.
$status = static function (string $route, int $user): int {
    wp_set_current_user($user);

    return rest_do_request(new WP_REST_Request('GET', $route))->get_status();
};

$administrator = get_users(['role' => 'administrator', 'number' => 1])[0] ?? null;
[$customer] = $account('customer');

$expect($status('/wp/v2/users', 0) === 401, 'Guests can list the shop\'s accounts.');
$expect($status('/wp/v2/Users', 0) === 401, 'Guests can list the shop\'s accounts with the route in capitals.');
$expect($status('/wp/v2/users/1', 0) === 401, 'Guests can look up an account by number.');
$expect($status('/wp/v2/users', $customer->ID) === 403, 'A customer can list the shop\'s accounts.');
$expect($administrator !== null && $status('/wp/v2/users', $administrator->ID) === 200, 'The administrator can no longer list the accounts – the editor needs that.');

wp_set_current_user(0);

// --- The login brake -------------------------------------------------------------
// Addresses from a range set aside for documentation (RFC 5737), a new one each run.

$failed = static fn (mixed $result): bool => $result instanceof WP_Error && $result->get_error_code() !== LoginThrottle::LOCKED;
$locked = static fn (mixed $result): bool => $result instanceof WP_Error && $result->get_error_code() === LoginThrottle::LOCKED;
$from = static function (string $address): void {
    $_SERVER['REMOTE_ADDR'] = $address;
};

$base = random_int(1, 200);
$addresses = ['192.0.2.'.$base, '192.0.2.'.($base + 1), '192.0.2.'.($base + 2), '192.0.2.'.($base + 3), '192.0.2.'.($base + 4)];
// IPv6 from the range set aside for documentation (RFC 3849): one /64 network, and a second one.
$network = sprintf('2001:db8:%x:1', $base);
$addresses[] = $network.'::/64';
$addresses[] = sprintf('2001:db8:%x:2', $base).'::/64';

$expect(has_action('wp_login_failed', [LoginThrottle::class, 'count']) !== false && has_action('wp_login', [LoginThrottle::class, 'forgive']) !== false, 'The login brake is not told about failed and successful logins.');

$from($addresses[0]);
$expect(LoginThrottle::address() === $addresses[0], 'The login brake does not see the address the request comes from.');

// A name without an account is braked like one with: the brake tells neither.
$names[] = $nobody = 'niemand-'.strtolower(wp_generate_password(8, false, false));

for ($attempt = 1; $attempt <= Attempts::PER_NAME; $attempt++) {
    $expect($failed(wp_authenticate($nobody, 'falsch')), "Failed login {$attempt} with a name without an account is not answered as a failed login.");
}

$expect($locked(wp_authenticate($nobody, 'falsch')), 'After '.Attempts::PER_NAME.' failed logins a name without an account is not locked.');

// An account: locked after as many failures – the right password included, however the name is written.
[$guest, $password] = $account('customer');
$names[] = $guest->user_login;

for ($attempt = 1; $attempt <= Attempts::PER_NAME; $attempt++) {
    wp_authenticate($guest->user_login, 'falsch-'.$attempt);
}

$refused = wp_authenticate($guest->user_login, $password);
$expect($locked($refused), 'A locked account gets in with the right password.');
$expect($locked($refused) && str_contains($refused->get_error_message(), 'Zu viele fehlgeschlagene Anmeldungen'), 'A locked login does not say why.');
$expect($locked(wp_authenticate(strtoupper($guest->user_login), $password)), 'A locked name gets in when written in capitals.');

// Other names at that address, and the same name elsewhere, are not braked by it.
$names[] = $other = 'jemand-'.strtolower(wp_generate_password(8, false, false));
$expect($failed(wp_authenticate($other, 'falsch')), 'Another name is locked along with the one that was tried.');

$from($addresses[1]);
$expect(wp_authenticate($guest->user_login, $password) instanceof WP_User, 'The account is locked at every address, not just where it was tried.');

// A login that succeeds forgives the failures before it.
$from($addresses[2]);
[$forgetful, $forgetfulPassword] = $account('customer');
$names[] = $forgetful->user_login;

for ($attempt = 1; $attempt < Attempts::PER_NAME; $attempt++) {
    wp_authenticate($forgetful->user_login, 'falsch');
}

$expect(wp_authenticate($forgetful->user_login, $forgetfulPassword) instanceof WP_User, 'The right password does not get in before the limit.');
LoginThrottle::forgive($forgetful->user_login);

for ($attempt = 1; $attempt < Attempts::PER_NAME; $attempt++) {
    $expect($failed(wp_authenticate($forgetful->user_login, 'falsch')), 'Failures from before a successful login still count against the account.');
}

// Many names from one address: the address is locked for every name.
$from($addresses[3]);

for ($attempt = 1; $attempt <= Attempts::PER_ADDRESS; $attempt++) {
    $names[] = $name = 'reihe-'.$attempt.'-'.strtolower(wp_generate_password(6, false, false));
    wp_authenticate($name, 'falsch');
}

$names[] = $fresh = 'neu-'.strtolower(wp_generate_password(8, false, false));
$expect($locked(wp_authenticate($fresh, 'falsch')), 'After '.Attempts::PER_ADDRESS.' failed logins from one address, a new name from there is not locked.');

// One name however it is written: capitals, an invisible character, full-width letters – the
// database finds the same account under each, so each must count against it.
$from($addresses[4]);
[$spelled, $spelledPassword] = $account('customer');
$fullWidth = static fn (string $text): string => implode('', array_map(static fn (string $character): string => ord($character) >= 0x21 && ord($character) <= 0x7E ? mb_chr(ord($character) + 0xFEE0, 'UTF-8') : $character, str_split($text)));
$spellings = [$spelled->user_login, strtoupper($spelled->user_login), "\u{200B}".$spelled->user_login, $fullWidth($spelled->user_login), ' '.$spelled->user_login."\u{00AD}"];

foreach (array_slice($spellings, 0, Attempts::PER_NAME) as $spelling) {
    wp_authenticate($spelling, 'falsch');
}

$expect($locked(wp_authenticate($spelled->user_login, $spelledPassword)), 'Writing a name differently each time gets past the brake.');

// A refused login is refused before the password is checked: it costs nothing, and how long it
// takes does not tell whether the account exists. WordPress checks passwords again afterwards.
$checked = 0;
$counter = static function (mixed $check) use (&$checked): mixed {
    $checked++;

    return $check;
};

add_filter('check_password', $counter);
wp_authenticate($spelled->user_login, $spelledPassword);
$expect($checked === 0, 'A locked login still has its password checked.');
$from($addresses[2]);
wp_authenticate($spelled->user_login, $spelledPassword);
$expect($checked === 1, 'After a refused login, the next login does not have its password checked.');
remove_filter('check_password', $counter);
$expect(has_filter('authenticate', 'wp_authenticate_username_password') === 20 && has_filter('authenticate', 'wp_authenticate_email_password') === 20, 'After a refused login WordPress\' password checks are not back in place.');

// The count is kept under a lock of the database, taken before the password is checked: logins
// from one connection sent all at once are checked one after the other.
$lock = null;
$probe = static function (mixed $user) use (&$lock): mixed {
    global $wpdb;

    $lock = $wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', 'stiqon_login_'.wp_hash('connection '.LoginThrottle::address())));

    return $user;
};

$from($addresses[4]);
add_filter('authenticate', $probe, 20);
wp_authenticate('irgendwer-'.strtolower(wp_generate_password(6, false, false)), 'falsch');
remove_filter('authenticate', $probe, 20);
$expect((string) $lock === '1', 'The password is checked without the lock of the connection being held.');

// IPv6: one /64 network is one connection, whatever address within it each attempt uses.
$names[] = $six = 'sechs-'.strtolower(wp_generate_password(8, false, false));

for ($attempt = 1; $attempt <= Attempts::PER_NAME; $attempt++) {
    $from($network.'::'.dechex($attempt * 4099));
    wp_authenticate($six, 'falsch');
}

$from($network.':ffff:ffff:ffff:ffff');
$expect(LoginThrottle::address() === $network.'::/64', 'An IPv6 address is not counted by its /64 network: '.LoginThrottle::address().'.');
$expect($locked(wp_authenticate($six, 'falsch')), 'Changing addresses within one IPv6 network gets past the brake.');
$from(sprintf('2001:db8:%x:2::1', $base));
$expect($failed(wp_authenticate($six, 'falsch')), 'Another IPv6 network is locked along with the one that was tried.');
$from('::ffff:'.$addresses[0]);
$expect(LoginThrottle::address() === $addresses[0], 'An IPv4 address written as IPv6 is a connection of its own.');

// --- Tidying up --------------------------------------------------------------------

foreach ($addresses as $address) {
    LoginThrottle::forget($address);
}

unset($_SERVER['REMOTE_ADDR']);

foreach ($accounts as $id) {
    wp_delete_user($id);
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('Second factor, login brake and the closed doors are as expected.');
