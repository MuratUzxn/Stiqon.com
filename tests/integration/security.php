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

    // Losing one of two methods changes nothing about the sessions; losing the last one – another
    // administrator resets it after a phone went missing – ends every session: the phone's too.
    Two_Factor_Core::disable_provider_for_user($staff->ID, 'Two_Factor_Email');
    $expect(count($sessions->get_all()) === 1, 'Switching off one of two methods ends the account\'s sessions.');
    Two_Factor_Core::disable_provider_for_user($staff->ID, 'Two_Factor_Totp');
    $expect($sessions->get_all() === [], 'Sessions stay valid after the account lost its last second factor: '.count($sessions->get_all()).' left.');

    // The same where the methods are deleted outright, as "wp two-factor disable" ends.
    Two_Factor_Core::enable_provider_for_user($staff->ID, 'Two_Factor_Totp');
    $sessions->create(time() + HOUR_IN_SECONDS);
    delete_user_meta($staff->ID, Two_Factor_Core::ENABLED_PROVIDERS_USER_META_KEY);
    $expect($sessions->get_all() === [], 'Sessions stay valid after the account\'s methods were deleted.');

    // And where recovery codes are still ticked but all used up: once the app is reset, Two Factor
    // can ask the account for nothing – it has lost its last factor.
    Two_Factor_Core::enable_provider_for_user($staff->ID, 'Two_Factor_Totp');
    Two_Factor_Core::enable_provider_for_user($staff->ID, 'Two_Factor_Backup_Codes');
    update_user_meta($staff->ID, Two_Factor_Backup_Codes::BACKUP_CODES_META_KEY, []);
    $sessions->create(time() + HOUR_IN_SECONDS);
    Two_Factor_Core::disable_provider_for_user($staff->ID, 'Two_Factor_Totp');
    $expect(! Two_Factor_Core::is_user_using_two_factor($staff->ID) && $sessions->get_all() === [], 'Sessions stay valid after the app was reset of an account whose recovery codes are used up.');

    // What else takes an account's last factor: its last recovery code used at a login, and the
    // app's secret deleted where the app is the only method.
    [$coder] = $account('editor');
    Two_Factor_Core::enable_provider_for_user($coder->ID, 'Two_Factor_Backup_Codes');
    [$lastCode] = Two_Factor_Backup_Codes::get_instance()->generate_codes($coder, ['number' => 1]);
    $coderSessions = WP_Session_Tokens::get_instance($coder->ID);
    $coderSessions->create(time() + HOUR_IN_SECONDS);
    $expect(Two_Factor_Backup_Codes::get_instance()->validate_code($coder, $lastCode) && $coderSessions->get_all() === [], 'Sessions stay valid after the account used its last recovery code, its only method.');

    [$appOnly] = $account('editor');
    Two_Factor_Totp::get_instance()->set_user_totp_key($appOnly->ID, Two_Factor_Totp::generate_key());
    Two_Factor_Core::enable_provider_for_user($appOnly->ID, 'Two_Factor_Totp');
    $appSessions = WP_Session_Tokens::get_instance($appOnly->ID);
    $appSessions->create(time() + HOUR_IN_SECONDS);
    delete_user_meta($appOnly->ID, Two_Factor_Totp::SECRET_META_KEY);
    $expect($appSessions->get_all() === [], 'Sessions stay valid after the secret of the account\'s only method, the app, was deleted.');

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

// Each address starts clean: a login tried by hand from one of them shortly before would count.
foreach ($addresses as $address) {
    LoginThrottle::forget($address);
}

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

// One name however it is written: every spelling under which the database finds the same account
// must count against it – capitals, invisible characters, full-width letters, other digits, and
// the name written in combining Latin letters (U+0363–U+036F), which the collation reads as the
// plain letters. The account's login is made of exactly the letters those exist for.
$from($addresses[4]);
$combining = ['a' => "\u{0363}", 'e' => "\u{0364}", 'i' => "\u{0365}", 'o' => "\u{0366}", 'u' => "\u{0367}", 'c' => "\u{0368}", 'd' => "\u{0369}", 'h' => "\u{036A}", 'm' => "\u{036B}", 'r' => "\u{036C}", 't' => "\u{036D}", 'v' => "\u{036E}", 'x' => "\u{036F}"];
$letters = array_keys($combining);
$login = implode('', array_map(static fn (): string => $letters[random_int(0, count($letters) - 1)], range(1, 12)));
$spelledPassword = wp_generate_password(24, false, false);
$spelledId = wp_insert_user(['user_login' => $login, 'user_pass' => $spelledPassword, 'user_email' => $login.'@example.com', 'role' => 'customer']);

if (is_wp_error($spelledId)) {
    WP_CLI::error('Could not create the account for the spellings: '.$spelledId->get_error_message());
}

$accounts[] = $spelledId;
$fullWidth = static fn (string $text): string => implode('', array_map(static fn (string $character): string => ord($character) >= 0x21 && ord($character) <= 0x7E ? mb_chr(ord($character) + 0xFEE0, 'UTF-8') : $character, str_split($text)));
$spellings = [strtr($login, $combining), strtoupper($login), "\u{200B}".$login, $fullWidth($login), ucfirst($login)];

foreach ($spellings as $attempt => $spelling) {
    // Each of them a way into the account – or the check would prove nothing about it.
    $expect(get_user_by('login', sanitize_user($spelling))?->ID === $spelledId, 'The database does not find the account under spelling '.($attempt + 1).': '.bin2hex($spelling).'.');
    $expect($failed(wp_authenticate($spelling, 'falsch')), 'Spelling '.($attempt + 1).' of a name is not answered as a failed login.');
}

$expect($locked(wp_authenticate($login, $spelledPassword)), 'Writing a name differently each time gets past the brake.');

// Digits the database reads as the same digits: Arabic-Indic, Devanagari, full-width.
$names[] = $digits = 'ziffer-'.strtolower(wp_generate_password(6, false, false)).'-12';

foreach (['-12', "-\u{0661}\u{0662}", "-\u{0967}\u{0968}", "-\u{FF11}\u{FF12}", "-1\u{06F2}"] as $ending) {
    wp_authenticate(substr($digits, 0, -3).$ending, 'falsch');
}

$expect($locked(wp_authenticate($digits, 'falsch')), 'Writing the digits of a name in another script gets past the brake.');

// Spaces at the end that the database fills away – a no-break space, an ideographic space and the
// others that weigh like a space – make no new name either.
[$padded, $paddedPassword] = $account('customer');
$names[] = $padded->user_login;

foreach (["\u{00A0}", "\u{3000}", "\u{2002}\u{00A0}", "\u{202F}", "\u{205F}\u{3000}"] as $attempt => $end) {
    $expect(get_user_by('login', sanitize_user($padded->user_login.$end))?->ID === $padded->ID, 'The database does not find the account with space '.($attempt + 1).' at the end of its name: '.bin2hex($end).'.');
    $expect($failed(wp_authenticate($padded->user_login.$end, 'falsch')), 'A name with space '.($attempt + 1).' at its end is not answered as a failed login.');
}

$expect($locked(wp_authenticate($padded->user_login, $paddedPassword)), 'Spaces at the end of a name get past the brake.');
$expect($locked(wp_authenticate($padded->user_login."\u{00A0}", $paddedPassword)), 'A locked name gets in with a no-break space at its end.');

// Nor with characters the database ignores after such a space: the space is weighed all the same.
[$hidden, $hiddenPassword] = $account('customer');
$names[] = $hidden->user_login;

foreach ([" \u{200B}", "\u{00A0}\u{200B}", " \u{2060}", "\u{3000}\u{FEFF}", " \u{034F}"] as $attempt => $end) {
    $expect(get_user_by('login', sanitize_user($hidden->user_login.$end))?->ID === $hidden->ID, 'The database does not find the account with ending '.($attempt + 1).': '.bin2hex($end).'.');
    $expect($failed(wp_authenticate($hidden->user_login.$end, 'falsch')), 'A name with ending '.($attempt + 1).' is not answered as a failed login.');
}

$expect($locked(wp_authenticate($hidden->user_login, $hiddenPassword)), 'A space followed by an ignored character at the end of a name gets past the brake.');

// A name longer than any login name or e-mail address – the account's own, made long with a character the
// database ignores, under which WordPress still finds the account – gets no password check: answered as a
// failed login, the right password too. Such names count as one name at a connection.
[$stretched, $stretchedPassword] = $account('customer');
$names[] = $stretched->user_login;
$long = $stretched->user_login.str_repeat("\u{200B}", 300);
$addresses[] = $longAddress = '203.0.113.'.$base;
LoginThrottle::forget($longAddress);
$from($longAddress);
$expect(get_user_by('login', sanitize_user($long))?->ID === $stretched->ID, 'The database does not find the account under its name made long.');
$answer = wp_authenticate($long, $stretchedPassword);
$expect($failed($answer) && $answer->get_error_code() === 'stiqon_login_failed', 'A name longer than any login name gets to the password check.');

for ($attempt = 2; $attempt <= Attempts::PER_NAME; $attempt++) {
    wp_authenticate($stretched->user_login.str_repeat("\u{200B}", 200 + $attempt), 'falsch');
}

$expect($locked(wp_authenticate($long.'x', 'falsch')), 'Logins with names longer than any login name are not counted, or not as one name.');

// Nor does a name WordPress changes once more when it looks up the account: wp_authenticate() passes it
// through sanitize_user(), get_user_by() does so again – "<login>%%4141" reaches the brake as "<login>%41"
// and is looked up as the login. The right password too; whatever the octets, such names count as one.
$addresses[] = $octetAddress = '203.0.113.'.($base + 1);
LoginThrottle::forget($octetAddress);
$from($octetAddress);
$expect(get_user_by('login', sanitize_user($stretched->user_login.'%%4141'))?->ID === $stretched->ID, 'WordPress does not find the account under its name with octets that come back.');
$answer = wp_authenticate($stretched->user_login.'%%4141', $stretchedPassword);
$expect($failed($answer) && $answer->get_error_code() === 'stiqon_login_failed', 'A name WordPress changes once more when it looks up the account gets to the password check.');

foreach (['%%4142', '%%4343', '%%4444', '%%4545'] as $octets) {
    wp_authenticate($octets.$stretched->user_login, 'falsch');
}

$expect($locked(wp_authenticate($stretched->user_login.'%%4646', 'falsch')), 'Logins with names WordPress changes once more are not counted, or not as one name.');

// A collation that weighs several levels (uca1400 accent- or case-sensitive, Thai) leaves no space to
// weigh, and under "_ai_cs" its weight keeps the marks its comparison passes over: names are weighed by
// its sibling that compares base letters only; where there is none, the end of a name is taken off by
// the database's own comparison, however long it is. Tried by pointing the brake at such collations
// for a moment.
if ($GLOBALS['wpdb']->get_var("SHOW COLLATION LIKE 'utf8mb4_uca1400_ai_cs'") !== null) {
    $collationOf = new ReflectionProperty(LoginThrottle::class, 'collation');
    $scaleOf = new ReflectionProperty(LoginThrottle::class, 'scale');
    $keyOf = new ReflectionMethod(LoginThrottle::class, 'nameKey');
    [$wasCollation, $wasScale] = [$collationOf->getValue(), $scaleOf->getValue()];
    $under = static function (string $collation, ?array $scale = null) use ($collationOf, $scaleOf): void {
        $collationOf->setValue(null, ['utf8mb4', $collation]);
        $scaleOf->setValue(null, $scale);
    };
    $keys = static fn (array $spellings): int => count(array_unique(array_map(static fn (string $spelling): string => $keyOf->invoke(null, $spelling), $spellings)));
    // Every spelling one the collation takes for the first – or the check would prove nothing.
    $one = static fn (string $collation, array $spellings): bool => array_filter($spellings, static fn (string $spelling): bool => $GLOBALS['wpdb']->get_var($GLOBALS['wpdb']->prepare("SELECT CONVERT(%s USING utf8mb4) COLLATE {$collation} = CONVERT(%s USING utf8mb4) COLLATE {$collation}", $spelling, $spellings[0])) !== '1') === [];
    $longEnds = ['ab', 'ab'.str_repeat(" \u{200B}", 40), 'ab '.str_repeat("\u{0640}", 70)];
    $marked = ['kunde3', "k\u{0305}unde3", "k\u{0305}\u{0305}unde3", "k\u{0305}\u{0305}\u{0305}unde3", "ku\u{20D0}nde3", "kunde3\u{0305}"];

    $under('utf8mb4_uca1400_as_ci');
    $expect($keys(['kunde3', "kunde\u{0663}", "kunde\u{06F3}", "kunde\u{0969}"]) === 1, 'Under a collation of several levels, digits of other scripts make new names.');
    $expect($keys(['ab', "ab\u{0640}", "ab\u{0640}\u{0640}", "ab \u{200B}", "ab\u{00A0}"]) === 1, 'Under a collation of several levels, characters it ignores or fills up at the end make new names.');
    $expect($one('utf8mb4_uca1400_as_ci', $longEnds) && $keys($longEnds) === 1, 'Under a collation of several levels, a long enough end of spaces and ignored characters makes new names.');
    $expect($keys(['ab', 'ac', 'abc']) === 3, 'Under a collation of several levels, different names share a key.');

    $under('utf8mb4_uca1400_ai_cs');
    $expect($one('utf8mb4_uca1400_ai_cs', $marked) && $keys($marked) === 1, 'Under an accent-insensitive, case-sensitive collation, marks inside a name make new names.');
    $expect($keys(['kunde3', 'kunde4', 'kunde34']) === 3, 'Under an accent-insensitive, case-sensitive collation, different names share a key.');

    // Without a sibling: as if there were none, and Thai, which has none.
    $under('utf8mb4_uca1400_as_ci', ['utf8mb4_uca1400_as_ci', '']);
    $expect($keys($longEnds) === 1, 'Where the end of a name is taken off by comparison, a long enough end makes new names.');
    $expect($keys(['kunde3', "kunde\u{0663}"]) === 1 && $keys(['ab', 'ac', 'abc']) === 3, 'Where the end of a name is taken off by comparison, it tells names apart wrongly.');

    // A success forgives nothing where names are weighed by the coarser sibling: one key there can hold the
    // failures of another account – "Opfer" beside "opfer" under a case-sensitive collation.
    $under('utf8mb4_uca1400_as_cs');
    $addresses[] = $twin = '198.51.100.'.$base;
    LoginThrottle::forget($twin);
    $from($twin);
    $victim = 'Zwilling-'.strtolower(wp_generate_password(6, false, false));

    for ($attempt = 1; $attempt < Attempts::PER_NAME; $attempt++) {
        wp_authenticate($victim, 'falsch');
    }

    LoginThrottle::forgive(strtolower($victim));
    $expect($failed(wp_authenticate($victim, 'falsch')) && $locked(wp_authenticate($victim, 'falsch')), 'Where names are weighed by a coarser sibling, a successful login under another account\'s name forgives the failures of this one.');

    if ($GLOBALS['wpdb']->get_var("SHOW COLLATION LIKE 'utf8mb4_thai_520_w2'") !== null) {
        $under('utf8mb4_thai_520_w2');
        $expect($one('utf8mb4_thai_520_w2', [$longEnds[0], $longEnds[1]]) && $keys([$longEnds[0], $longEnds[1]]) === 1, 'Under the Thai collation, a long enough end of spaces and ignored characters makes new names.');
        $expect($keys(['ab', 'ac', 'abc']) === 3, 'Under the Thai collation, different names share a key.');
    }

    $collationOf->setValue(null, $wasCollation);
    $scaleOf->setValue(null, $wasScale);
}

// A name of nothing but what the database ignores is still a name – not a free pass.
$from($addresses[2]);

for ($attempt = 1; $attempt <= Attempts::PER_NAME; $attempt++) {
    wp_authenticate(str_repeat("\u{200B}", $attempt), 'falsch');
}

$expect($locked(wp_authenticate("\u{2060}", 'falsch')), 'Names of nothing but invisible characters get past the brake.');
$from($addresses[4]);

// A refused login is refused before the password is checked: it costs nothing, and how long it
// takes does not tell whether the account exists. WordPress checks passwords again afterwards.
$checked = 0;
$counter = static function (mixed $check) use (&$checked): mixed {
    $checked++;

    return $check;
};

add_filter('check_password', $counter);
wp_authenticate($login, $spelledPassword);
$expect($checked === 0, 'A locked login still has its password checked.');
$from($addresses[2]);
wp_authenticate($login, $spelledPassword);
$expect($checked === 1, 'After a refused login, the next login does not have its password checked.');
remove_filter('check_password', $counter);
$expect(has_filter('authenticate', 'wp_authenticate_username_password') === 20 && has_filter('authenticate', 'wp_authenticate_email_password') === 20, 'After a refused login WordPress\' password checks are not back in place.');

// A login with an empty password is no failed login to WordPress and nothing to count – but the
// lock of the connection must not stay with it for the rest of the page.
$connectionLock = static function (): ?string {
    global $wpdb;

    return $wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)', 'stiqon_login_'.wp_hash('connection '.LoginThrottle::address())));
};

$from($addresses[3]);
wp_authenticate('leer-'.strtolower(wp_generate_password(6, false, false)), '');
$expect($connectionLock() === null, 'A login with an empty password keeps the lock of the connection.');
$from($addresses[4]);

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

// With a second factor, a login is finished at the right code – not at the password. So the
// password does not forgive the failures of the name, a locked name gets no code checked – at the
// login and where Two Factor asks for the code again –, and the right code forgives. All of it as
// Two Factor calls it: through its hooks, ahead of its own handlers.
if (TwoFactorRequired::available()) {
    $expect(has_action('login_form_validate_2fa', [LoginThrottle::class, 'refuseCode']) === 0 && has_action('login_form_validate_2fa', ['Two_Factor_Core', 'login_form_validate_2fa']) === 10, 'The brake does not look at a code before Two Factor checks it.');
    $expect(has_action('login_form_revalidate_2fa', [LoginThrottle::class, 'refuseRevalidation']) === 0 && has_action('login_form_revalidate_2fa', ['Two_Factor_Core', 'login_form_revalidate_2fa']) === 10, 'The brake does not look at a code asked again before Two Factor checks it.');

    $from($addresses[0]);
    [$staffer, $stafferPassword] = $account('shop_manager');
    $names[] = $staffer->user_login;
    $names[] = $staffer->user_email;
    $totp = Two_Factor_Totp::get_instance();
    $totp->set_user_totp_key($staffer->ID, Two_Factor_Totp::generate_key());
    Two_Factor_Core::enable_provider_for_user($staffer->ID, 'Two_Factor_Totp');

    for ($attempt = 1; $attempt < Attempts::PER_NAME; $attempt++) {
        wp_authenticate($staffer->user_login, 'falsch');
    }

    $expect(wp_authenticate($staffer->user_login, $stafferPassword) instanceof WP_User, 'The right password of an account with a second factor is refused before the limit.');
    // As WordPress announces the login (wp_login) – where Two Factor's own handler shows the form for
    // the code and ends the request, so not through the hook here.
    LoginThrottle::forgive($staffer->user_login, $staffer);
    // Two Factor turns codes away unchecked while they come too fast: no failure.
    do_action('wp_login_failed', $staffer->user_login, new WP_Error('two_factor_too_fast', 'Zu schnell'));
    $expect(wp_authenticate($staffer->user_login, $stafferPassword) instanceof WP_User, 'Two Factor\'s answer that codes come too fast counts as a failed login.');
    // A wrong code is a failure: this one is the name's fifth.
    do_action('wp_login_failed', $staffer->user_login, new WP_Error('invalid_code', 'Code'));
    $expect($locked(wp_authenticate($staffer->user_login, $stafferPassword)), 'The right password forgives the failures of an account whose login is finished only with the code.');

    // The code step itself, with Two Factor's own handlers out of the way (they end the request).
    $refusedBy = static function (string $hook): ?string {
        remove_action($hook, ['Two_Factor_Core', $hook]);

        try {
            do_action($hook);

            return null;
        } catch (RuntimeException $refusal) {
            return $refusal->getMessage();
        } finally {
            add_action($hook, ['Two_Factor_Core', $hook]);
        }
    };
    $dying = static fn (): Closure => static function (string $message): never {
        throw new RuntimeException($message);
    };
    add_filter('wp_die_handler', $dying);
    $_REQUEST['wp-auth-id'] = (string) $staffer->ID;

    // Without the nonce of a login in progress, the brake says nothing – it would tell whose
    // account a locked name is.
    $expect($refusedBy('login_form_validate_2fa') === null, 'The code step answers a request without a login nonce.');
    $_REQUEST['wp-auth-nonce'] = 'erfunden';
    $expect($refusedBy('login_form_validate_2fa') === null, 'The code step answers a request with a nonce that was never handed out.');

    // While a login of the account is in progress, a made-up nonce gets no answer either – and the
    // brake reports no failed nonce of its own: Two Factor does that, once.
    $failedNonces = 0;
    $countFailedNonce = static function () use (&$failedNonces): void {
        $failedNonces++;
    };
    add_action('two_factor_login_nonce_failed', $countFailedNonce);
    $nonce = Two_Factor_Core::create_login_nonce($staffer->ID);
    $expect($refusedBy('login_form_validate_2fa') === null, 'The code step answers a made-up nonce while a login of the account is in progress.');
    $expect($failedNonces === 0, 'The brake reports a failed login nonce of its own – Two Factor reports it again.');
    remove_action('two_factor_login_nonce_failed', $countFailedNonce);

    // An expired nonce, as Two Factor would have stored it: its hash made with its expiration.
    $stored = get_user_meta($staffer->ID, Two_Factor_Core::USER_META_NONCE_KEY, true);
    $past = time() - 1;
    update_user_meta($staffer->ID, Two_Factor_Core::USER_META_NONCE_KEY, ['expiration' => $past, 'key' => wp_hash(wp_json_encode(['user_id' => $staffer->ID, 'expiration' => $past, 'key' => $nonce['key']]), 'nonce')]);
    $_REQUEST['wp-auth-nonce'] = $nonce['key'];
    $expect($refusedBy('login_form_validate_2fa') === null, 'The code step answers an expired nonce.');
    update_user_meta($staffer->ID, Two_Factor_Core::USER_META_NONCE_KEY, $stored);
    $refusal = $refusedBy('login_form_validate_2fa');
    $expect($refusal !== null && str_contains($refusal, 'Zu viele fehlgeschlagene Anmeldungen'), 'The code of a locked name is checked at the login: '.($refusal ?? 'not refused').'.');

    wp_set_current_user($staffer->ID);
    $refusal = $refusedBy('login_form_revalidate_2fa');
    $expect($refusal !== null && str_contains($refusal, 'Zu viele fehlgeschlagene Anmeldungen'), 'The code of a locked name is checked where Two Factor asks for it again: '.($refusal ?? 'not refused').'.');

    do_action('two_factor_user_authenticated', $staffer, $totp);
    $expect($refusedBy('login_form_validate_2fa') === null && $refusedBy('login_form_revalidate_2fa') === null, 'After the right code the name is still locked.');

    // Logged in with the e-mail address: the right code forgives the address too.
    for ($attempt = 1; $attempt < Attempts::PER_NAME; $attempt++) {
        wp_authenticate($staffer->user_email, 'falsch');
    }

    do_action('two_factor_user_revalidated', $staffer, $totp);
    $expect($failed(wp_authenticate($staffer->user_email, 'falsch')) && wp_authenticate($staffer->user_email, $stafferPassword) instanceof WP_User, 'The right code does not forgive the failures of the e-mail address that was typed.');

    Two_Factor_Core::delete_login_nonce($staffer->ID);
    remove_filter('wp_die_handler', $dying);
    unset($_REQUEST['wp-auth-id'], $_REQUEST['wp-auth-nonce']);
    wp_set_current_user(0);
}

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
