<?php

namespace Stiqon\Shop\Launch;

use Stiqon\Shop\Security\TwoFactorRequired;
use Stiqon\Shop\Setup\Defaults;
use WP_Post;
use WP_Term;
use WP_User;

/**
 * The check before opening the shop: what has to be in place before customers
 * may order (required), and what should be (recommended). Each check says
 * what it found and where in the administration it is put right.
 *
 * A check is an array:
 *   id        short name, for tests
 *   title     what is checked, as a heading
 *   required  whether the shop may not open without it
 *   ok        whether it is met
 *   detail    what was found – what is missing, or that all is well
 *   fix       null, or ['label' => …, 'url' => …, 'capability' => …] for where
 *             to put it right, and what an account needs to open that page
 *
 * The filter "stiqon_launch_checks" receives the list, for a shop that has to
 * judge a point differently – and for tests that need every point met.
 */
final class Checks
{
    /** The legal pages a German shop needs, by the purpose WooCommerce and Germanized know them by. */
    private const LEGAL_PAGES = [
        'terms' => 'AGB',
        'revocation' => 'Widerrufsbelehrung',
        'data_security' => 'Datenschutzerklärung',
        'imprint' => 'Impressum',
        'shipping_costs' => 'Versand und Zahlung',
    ];

    /** Files the local sites put into wp-content/mu-plugins, which no live shop may carry. */
    private const DEVELOPMENT_FILES = ['stiqon-dev-mail.php', 'stiqon-dev-login.php', 'local-environment.php'];

    private const MOLLIE = 'mollie-payments-for-woocommerce';

    /** The search engines a robots.txt is read for, by the name its rules use for their crawler. */
    private const SEARCH_ENGINES = ['Google' => 'Googlebot', 'Bing' => 'bingbot'];

    /**
     * The web server's variables for the request at hand; null: those of this
     * request – none on the command line, where WP-CLI makes up a document
     * root (the installation's folder).
     */
    private static ?array $server = null;

    /**
     * @return list<array{id: string, title: string, required: bool, ok: bool, detail: string, fix: ?array{label: string, url: string, capability: string}}>
     */
    public static function all(): array
    {
        $checks = [
            self::legalPages(),
            self::company(),
            self::bankDetails(),
            self::shipping(),
            self::deliveryTime(),
            self::exampleProducts(),
            self::payment(),
            self::secondFactor(),
            self::https(),
            self::development(),
            self::searchEngines(),
            self::robotsFile(),
            self::permalinks(),
            self::sampleContent(),
            self::updates(),
            self::php(),
            self::cron(),
            self::privacy(),
        ];

        /**
         * The checks before opening the shop.
         *
         * @param list<array> $checks As described in the class.
         */
        $filtered = apply_filters('stiqon_launch_checks', $checks);

        // A callback that forgets to return the list changes nothing. What is no check is left out;
        // a check that does not say it is met, or that it is only a recommendation, is a required
        // point that is open.
        if (! is_array($filtered)) {
            $filtered = $checks;
        }

        return array_values(array_map([self::class, 'normalised'], array_filter($filtered, 'is_array')));
    }

    /**
     * Whether the shop may open: there are required points, and every one is met.
     *
     * @param list<array{required: bool, ok: bool}> $checks
     */
    public static function ready(array $checks): bool
    {
        return array_filter($checks, static fn (array $check): bool => $check['required']) !== [] && Texts::canOpen($checks);
    }

    private static function normalised(array $check): array
    {
        $fix = $check['fix'] ?? null;
        $text = static fn (mixed $value, string $instead): string => is_string($value) && trim($value) !== '' ? $value : $instead;

        return [
            'id' => $text($check['id'] ?? null, 'unbekannt'),
            'title' => $text($check['title'] ?? null, 'Unbenannter Punkt'),
            'required' => ($check['required'] ?? true) !== false,
            'ok' => ($check['ok'] ?? false) === true,
            'detail' => $text($check['detail'] ?? null, 'Der Punkt sagt nicht, was er gefunden hat.'),
            'fix' => is_array($fix) && is_string($fix['label'] ?? null) && is_string($fix['url'] ?? null)
                ? ['label' => $fix['label'], 'url' => $fix['url'], 'capability' => $text($fix['capability'] ?? null, 'manage_woocommerce')]
                : null,
        ];
    }

    private static function check(string $id, string $title, bool $required, bool $ok, string $detail, ?string $label = null, ?string $url = null, string $capability = 'manage_woocommerce'): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'required' => $required,
            'ok' => $ok,
            'detail' => $detail,
            'fix' => $label !== null && $url !== null ? ['label' => $label, 'url' => $url, 'capability' => $capability] : null,
        ];
    }

    /**
     * Names a list for a sentence: "A", "A und B", "A, B und C".
     *
     * @param list<string> $items
     */
    private static function listed(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items).' und '.$last;
    }

    private static function legalPages(): array
    {
        $missing = [];
        $placeholders = [];

        foreach (self::LEGAL_PAGES as $purpose => $title) {
            $id = function_exists('wc_get_page_id') ? (int) wc_get_page_id($purpose) : (int) get_option("woocommerce_{$purpose}_page_id");

            if ($id <= 0 && $purpose === 'data_security') {
                $id = (int) get_option('wp_page_for_privacy_policy');
            }

            if ($id <= 0 || get_post_status($id) !== 'publish' || (string) get_post_field('post_password', $id) !== '') {
                $missing[] = $title;
            } elseif (Texts::isPlaceholder(self::rendered((string) get_post_field('post_content', $id)))) {
                $placeholders[] = $title;
            }
        }

        $problems = [];

        $quoted = static fn (array $titles): array => array_map(static fn (string $title): string => "„{$title}“", $titles);

        if ($missing !== []) {
            $problems[] = 'Es fehlt, ist nicht veröffentlicht oder steht hinter einem Passwort: '.self::listed($quoted($missing)).'.';
        }

        if ($placeholders !== []) {
            $problems[] = 'Noch Platzhalter statt geprüftem Text: '.self::listed($quoted($placeholders)).'.';
        }

        return self::check(
            'legal-pages',
            'Rechtstexte',
            true,
            $problems === [],
            $problems === [] ? 'AGB, Widerrufsbelehrung, Datenschutzerklärung, Impressum sowie „Versand und Zahlung“ stehen.' : implode(' ', $problems).' Die Texte liefert eine Anwältin, ein Anwalt oder ein Rechtstext-Dienst.',
            'Seiten bearbeiten',
            admin_url('edit.php?post_type=page'),
            'edit_pages',
        );
    }

    /**
     * A page's content with its blocks drawn: a text kept in a synced pattern, or
     * written by a legal-text service's block, is the page's text too.
     */
    private static function rendered(string $content): string
    {
        return function_exists('do_blocks') && has_blocks($content) ? do_blocks($content) : $content;
    }

    private static function company(): array
    {
        $general = ['WooCommerce → Einstellungen → Allgemein', admin_url('admin.php?page=wc-settings&tab=general'), 'manage_woocommerce'];
        $fields = [
            'Straße' => [(string) get_option('woocommerce_store_address'), $general],
            'Ort' => [(string) get_option('woocommerce_store_city'), $general],
            'Postleitzahl' => [(string) get_option('woocommerce_store_postcode'), $general],
            'Absenderadresse der E-Mails' => [(string) get_option('woocommerce_email_from_address'), ['WooCommerce → Einstellungen → E-Mails', admin_url('admin.php?page=wc-settings&tab=email'), 'manage_woocommerce']],
            'E-Mail-Adresse der Verwaltung' => [(string) get_option('admin_email'), ['Einstellungen → Allgemein', admin_url('options-general.php'), 'manage_options']],
        ];

        $open = [];
        $places = [];

        foreach ($fields as $label => [$value, $place]) {
            // "12345" is the example postcode: as a postcode it is no proof either way.
            if (trim($value) === '' || Texts::looksLikeExample($value) || ($label === 'Postleitzahl' && trim($value) === '12345')) {
                $open[] = $label;
                $places[$place[0]] ??= $place;
            }
        }

        $first = reset($places) ?: $general;

        return self::check(
            'company',
            'Angaben zum Unternehmen',
            true,
            $open === [],
            $open === [] ? 'Anschrift und E-Mail-Adressen sind eingetragen.' : 'Noch leer oder ein Beispiel: '.self::listed($open).' (unter '.self::listed(array_keys($places)).').',
            $first[0],
            $first[1],
            $first[2],
        );
    }

    private static function bankDetails(): array
    {
        $fix = ['Vorkasse einrichten', admin_url('admin.php?page=wc-settings&tab=checkout&section=bacs')];

        if ((get_option('woocommerce_bacs_settings')['enabled'] ?? 'no') !== 'yes') {
            return self::check('bank-details', 'Bankverbindung für Vorkasse', true, true, 'Vorkasse ist nicht angeboten.', ...$fix);
        }

        $accounts = array_filter((array) get_option('woocommerce_bacs_accounts', []), 'is_array');
        $examples = array_filter($accounts, static function (array $account): bool {
            foreach (['account_name', 'bank_name', 'bic'] as $field) {
                if (Texts::looksLikeExample((string) ($account[$field] ?? ''))) {
                    return true;
                }
            }

            return ! Texts::isIban((string) ($account['iban'] ?? ''));
        });

        $ok = $accounts !== [] && $examples === [];

        return self::check(
            'bank-details',
            'Bankverbindung für Vorkasse',
            true,
            $ok,
            match (true) {
                $ok => 'Das Konto, auf das Kunden überweisen, ist eingetragen.',
                $accounts === [] => 'Vorkasse ist angeboten, aber kein Konto eingetragen.',
                default => 'Das eingetragene Konto ist ein Beispiel oder hat keine gültige IBAN.',
            },
            ...$fix,
        );
    }

    private static function shipping(): array
    {
        $methods = [];

        if (class_exists('WC_Shipping_Zones')) {
            foreach (\WC_Shipping_Zones::get_zones() as $zone) {
                foreach ($zone['shipping_methods'] ?? [] as $method) {
                    if (($method->enabled ?? 'no') === 'yes') {
                        $methods[] = (string) $method->get_title();
                    }
                }
            }
        }

        $examples = array_values(array_filter($methods, [Texts::class, 'looksLikeExample']));
        $ok = $methods !== [] && $examples === [];

        return self::check(
            'shipping',
            'Versandkosten',
            true,
            $ok,
            match (true) {
                $ok => 'Versandarten: '.self::listed($methods).'.',
                $methods === [] => 'Es gibt keine Versandart: Bestellungen könnten nicht abgeschlossen werden.',
                default => 'Noch ein Beispiel: '.self::listed($examples).'. Bitte Bezeichnung und Preis Ihrer echten Versandkosten eintragen.',
            },
            'Versand einstellen',
            admin_url('admin.php?page=wc-settings&tab=shipping'),
        );
    }

    private static function deliveryTime(): array
    {
        $term = self::defaultDeliveryTime();
        $name = $term instanceof WP_Term ? $term->name : '';
        $ok = $name !== '' && ! Texts::looksLikeExample($name);

        return self::check(
            'delivery-time',
            'Lieferzeit',
            true,
            $ok,
            $ok ? "Produkte ohne eigene Lieferzeit nennen „{$name}“." : ($name === '' ? 'Es ist keine Lieferzeit für alle Produkte eingestellt.' : "Noch das Beispiel „{$name}“."),
            'Germanized: Lieferzeiten',
            admin_url('admin.php?page=wc-settings&tab=germanized-shopmarks&section=delivery_times'),
        );
    }

    /**
     * The delivery time Germanized prints for every product without one of its own.
     * Germanized keeps it by its slug (since 3.8; before, by its id) and still reads
     * either – so does this.
     */
    private static function defaultDeliveryTime(): ?WP_Term
    {
        $stored = trim((string) get_option('woocommerce_gzd_default_delivery_time'));

        if ($stored === '' || ! taxonomy_exists('product_delivery_time')) {
            return null;
        }

        $term = get_term_by('slug', $stored, 'product_delivery_time');

        if (! $term instanceof WP_Term && ctype_digit($stored)) {
            $term = get_term((int) $stored, 'product_delivery_time');
        }

        return $term instanceof WP_Term ? $term : null;
    }

    private static function exampleProducts(): array
    {
        $count = count(get_posts([
            'post_type' => 'product',
            'post_status' => 'publish',
            'meta_key' => '_stiqon_example',
            'fields' => 'ids',
            'numberposts' => -1,
            'suppress_filters' => true,
        ]));

        return self::check(
            'example-products',
            'Beispielprodukte',
            true,
            $count === 0,
            $count === 0 ? 'Es sind keine Beispielprodukte mehr veröffentlicht.' : sprintf('%d Beispielprodukte mit erfundenen Preisen sind noch veröffentlicht. Bitte durch echte Produkte ersetzen oder in den Entwurf nehmen.', $count),
            'Produkte',
            admin_url('edit.php?post_type=product'),
            'edit_products',
        );
    }

    private static function payment(): array
    {
        $enabled = [];

        if (function_exists('WC') && WC()->payment_gateways()) {
            foreach (WC()->payment_gateways()->payment_gateways() as $gateway) {
                if (($gateway->enabled ?? 'no') === 'yes') {
                    $enabled[] = (string) $gateway->get_title();
                }
            }
        }

        $problems = [];

        if ($enabled === []) {
            $problems[] = 'Es ist keine Zahlungsart eingeschaltet.';
        }

        if (in_array(self::MOLLIE.'/'.self::MOLLIE.'.php', (array) get_option('active_plugins', []), true)) {
            if (get_option(self::MOLLIE.'_test_mode_enabled') === 'yes') {
                $problems[] = 'Mollie ist im Test-Modus: Kunden würden nichts bezahlen.';
            }

            if (trim((string) get_option(self::MOLLIE.'_live_api_key')) === '') {
                $problems[] = 'Für Mollie ist kein Live-Schlüssel eingetragen.';
            }
        }

        return self::check(
            'payment',
            'Zahlung',
            true,
            $problems === [],
            $problems === [] ? 'Angeboten: '.self::listed($enabled).'.' : implode(' ', $problems),
            'Zahlungen einstellen',
            admin_url('admin.php?page=wc-settings&tab=checkout'),
        );
    }

    private static function secondFactor(): array
    {
        $fix = ['Benutzer', admin_url('users.php'), 'list_users'];

        if (! TwoFactorRequired::available()) {
            return self::check('second-factor', 'Zweiter Faktor für alle Verwaltungskonten', true, false, 'Das Plugin „Two Factor“ ist nicht aktiv: Verwaltungskonten melden sich nur mit dem Passwort an.', 'Plugins', admin_url('plugins.php'), 'activate_plugins');
        }

        $outstanding = array_map(
            static fn (WP_User $user): string => $user->user_login,
            array_values(array_filter(
                get_users(['capability__in' => ['edit_posts', 'manage_woocommerce'], 'fields' => 'all']),
                [TwoFactorRequired::class, 'outstanding'],
            )),
        );

        return self::check(
            'second-factor',
            'Zweiter Faktor für alle Verwaltungskonten',
            true,
            $outstanding === [],
            $outstanding === [] ? 'Jedes Konto, das mehr darf als ein Kunde, meldet sich mit einem zweiten Faktor an.' : 'Noch ohne zweiten Faktor: '.self::listed($outstanding).'. Diese Konten richten ihn bei der nächsten Anmeldung ein – oder werden gelöscht, wenn sie niemand mehr braucht.',
            ...$fix,
        );
    }

    private static function https(): array
    {
        $ok = wp_is_using_https();

        return self::check(
            'https',
            'Verschlüsselte Verbindung (HTTPS)',
            true,
            $ok,
            $ok ? 'Der Shop ist nur über HTTPS erreichbar.' : 'Die Adresse des Shops beginnt nicht mit https://. Beim Hoster ein Zertifikat einrichten (meist kostenlos über Let’s Encrypt), dann die Adresse umstellen.',
            'Allgemeine Einstellungen',
            admin_url('options-general.php'),
            'manage_options',
        );
    }

    private static function development(): array
    {
        $problems = [];

        if (in_array(wp_get_environment_type(), ['local', 'development'], true)) {
            $problems[] = 'Die Installation hält sich für eine Entwicklungsumgebung (WP_ENVIRONMENT_TYPE in wp-config.php).';
        }

        $files = array_values(array_filter(self::DEVELOPMENT_FILES, static fn (string $file): bool => is_file(WPMU_PLUGIN_DIR.'/'.$file)));

        if ($files !== []) {
            $problems[] = 'In wp-content/mu-plugins liegen Dateien der Entwicklung: '.self::listed($files).'.';
        }

        if (defined('WP_DEBUG') && WP_DEBUG && (! defined('WP_DEBUG_DISPLAY') || WP_DEBUG_DISPLAY)) {
            $problems[] = 'Fehlermeldungen erscheinen auf den Seiten (WP_DEBUG ohne WP_DEBUG_DISPLAY = false).';
        }

        foreach (self::publicErrorLogs(defined('WP_DEBUG_LOG') ? WP_DEBUG_LOG : false, defined('WP_DEBUG') && WP_DEBUG) as $log => $written) {
            $problems[] = $written
                ? 'WordPress schreibt sein Fehlerprotokoll ins Web-Verzeichnis ('.$log.'); von dort lässt es sich abrufen (WP_DEBUG_LOG in wp-config.php).'
                : 'Im Web-Verzeichnis liegt ein altes Fehlerprotokoll ('.$log.'), das sich abrufen lässt: bitte löschen.';
        }

        return self::check(
            'development',
            'Keine Spuren der Entwicklung',
            true,
            $problems === [],
            $problems === [] ? 'Die Installation ist für den Betrieb eingestellt.' : implode(' ', $problems),
        );
    }

    /**
     * Error logs a visitor could download: the one WordPress writes while
     * WP_DEBUG is on, and one left behind – wherever such a file lies in a folder
     * the web server serves (webRoots()). Path => whether WordPress writes to it
     * now.
     *
     * @param mixed $setting   the value of WP_DEBUG_LOG
     * @param bool  $debugging whether WP_DEBUG is on
     * @return array<string, bool>
     */
    public static function publicErrorLogs(mixed $setting, bool $debugging): array
    {
        $files = self::errorLogFiles($setting);
        $logs = [];

        foreach ($debugging ? $files : [] as $path) {
            $logs[$path] = true;
        }

        foreach ([WP_CONTENT_DIR.'/debug.log', ...$files] as $path) {
            if (! isset($logs[$path]) && is_file($path) && filesize($path) > 0) {
                $logs[$path] = false;
            }
        }

        $roots = self::webRoots();

        // A log that is no file nobody can download: a link to /dev/null or /dev/stderr, where some
        // setups send it.
        return array_filter($logs, static fn (string $path): bool => (! file_exists($path) || is_file($path)) && self::served($path, $roots), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Whether a visitor can download the file at a path: as the web server
     * reaches it – the path as written, lying in a folder it serves, through
     * whatever links on the way, where it leads where the system takes it (a
     * ".." right after a link does not) – or in a folder it serves as the system
     * takes the path (resolved()): the file's entry in its folder, which the
     * server follows where it is a link, and where what is written lands.
     *
     * @param list<string> $roots
     */
    private static function served(string $path, array $roots): bool
    {
        $path = wp_normalize_path($path);
        $candidates = [];

        if (self::resolved(self::lexical($path)) === self::resolved($path)) {
            $candidates[] = self::lexical($path);
        }

        $candidates[] = rtrim(self::resolved(dirname($path)), '/').'/'.basename($path);
        $candidates[] = self::resolved($path);

        foreach ($candidates as $candidate) {
            foreach ($roots as $root) {
                if (str_starts_with($candidate, $root)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The files WP_DEBUG_LOG names, read as wp_debug_mode() reads it: true or "1"
     * is wp-content/debug.log, nothing at all ("" or "0") is none, and so is
     * "syslog", which PHP sends to the system's logger; any other text is a path.
     * A relative one (even "false") lands in the directory each request runs in:
     * the installation's and wp-admin's, and the site's root (siteRoots()) – all
     * are named.
     *
     * @return list<string>
     */
    private static function errorLogFiles(mixed $setting): array
    {
        if (in_array(strtolower(is_scalar($setting) ? (string) $setting : ''), ['true', '1'], true)) {
            return [WP_CONTENT_DIR.'/debug.log'];
        }

        // Nothing at all, or "syslog": PHP's name for the system's logger, no file.
        if (! is_string($setting) || ! $setting || $setting === 'syslog') {
            return [];
        }

        if (path_is_absolute($setting)) {
            return [$setting];
        }

        $relative = ltrim($setting, '/\\');

        $directories = array_values(array_unique(array_map(static fn (string $directory): string => trailingslashit(wp_normalize_path($directory)), [ABSPATH, ABSPATH.'wp-admin', ...self::siteRoots()])));

        return array_map(static fn (string $directory): string => $directory.$relative, $directories);
    }

    /**
     * The folders the web server serves files from: the installation, wp-content,
     * the site's roots (siteRoots()) and the server's own document root – each as
     * written and as the system finds it – and the folders linked straight into
     * them (a shared logs or uploads folder of a deployment), by where they lie.
     *
     * @return list<string>
     */
    private static function webRoots(): array
    {
        $roots = [];

        foreach (array_filter([ABSPATH, WP_CONTENT_DIR, ...self::siteRoots(), self::documentRoot('DOCUMENT_ROOT')]) as $root) {
            $roots[] = trailingslashit(self::lexical($root));
            $real = realpath($root);

            if (is_string($real)) {
                $roots[] = trailingslashit(wp_normalize_path($real));
            }

            foreach (is_dir($root) ? (scandir($root) ?: []) : [] as $entry) {
                $inside = rtrim($root, '/\\').'/'.$entry;

                if ($entry !== '.' && $entry !== '..' && is_link($inside) && is_dir($inside) && is_string($target = realpath($inside))) {
                    $roots[] = trailingslashit(wp_normalize_path($target));
                }
            }
        }

        return array_values(array_unique($roots));
    }

    /**
     * The folders the site's own index.php runs in, beyond the installation: the
     * web server's document root for the request at hand – the one of the
     * matching alias or user folder where there is one (Apache's
     * CONTEXT_DOCUMENT_ROOT) – and, where WordPress lives in a folder of its own
     * (the site at https://shop.example, WordPress at https://shop.example/wp),
     * the folder above the installation.
     *
     * @return list<string>
     */
    private static function siteRoots(): array
    {
        $roots = array_filter([self::documentRoot('CONTEXT_DOCUMENT_ROOT') ?? self::documentRoot('DOCUMENT_ROOT')]);

        $home = trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
        $site = trim((string) wp_parse_url(site_url(), PHP_URL_PATH), '/');

        if ($site !== $home && ($home === '' || str_starts_with($site, $home.'/'))) {
            $folder = $home === '' ? $site : substr($site, strlen($home) + 1);
            $installation = rtrim(wp_normalize_path(ABSPATH), '/');

            if (str_ends_with($installation, '/'.$folder)) {
                $roots[] = substr($installation, 0, -strlen($folder));
            }
        }

        return array_values(array_unique($roots));
    }

    /** A document root the web server names for the request at hand, where it is a folder; null on the command line. */
    private static function documentRoot(string $variable): ?string
    {
        $server = self::$server ?? (PHP_SAPI === 'cli' ? [] : $_SERVER);
        $folder = isset($server[$variable]) && is_string($server[$variable]) ? trim($server[$variable]) : '';

        return $folder !== '' && is_dir($folder) ? trailingslashit(wp_normalize_path($folder)) : null;
    }

    /**
     * A path as the system takes it: as far as it exists, resolved – links and
     * ".." after them included; what does not exist yet (a folder not made, the
     * file itself) appended as written.
     */
    private static function resolved(string $path): string
    {
        $parts = explode('/', wp_normalize_path($path));

        for ($kept = count($parts); $kept > 0; $kept--) {
            $head = implode('/', array_slice($parts, 0, $kept));
            $real = realpath($head === '' ? '/' : $head);

            if (is_string($real)) {
                return self::lexical(rtrim(wp_normalize_path($real), '/').'/'.implode('/', array_slice($parts, $kept)));
            }
        }

        return self::lexical($path);
    }

    /** A path with "." and ".." taken out, without asking the file system. */
    private static function lexical(string $path): string
    {
        $parts = [];

        foreach (explode('/', wp_normalize_path($path)) as $index => $part) {
            if ($part === '..') {
                if (count($parts) > 1) {
                    array_pop($parts);
                }
            } elseif ($part !== '.' && ($part !== '' || $index === 0)) {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    private static function searchEngines(): array
    {
        $ok = (string) get_option('blog_public') === '1';

        return self::check(
            'search-engines',
            'Suchmaschinen',
            false,
            $ok,
            $ok ? 'Suchmaschinen dürfen den Shop aufnehmen.' : 'Suchmaschinen werden gebeten, den Shop nicht aufzunehmen. Zum Start meist umstellen.',
            'Einstellungen „Lesen“',
            admin_url('options-reading.php'),
            'manage_options',
        );
    }

    /**
     * The file robots.txt at the root of the shop's domain. Where the shop is the
     * domain, WordPress writes one itself – with the address of the sitemap in
     * it –, and a file in the folder the domain is served from stands in its
     * place; where the shop lives in a folder of its domain, WordPress writes
     * none, and only the domain's file can name the sitemap. One a hoster or a
     * test system left behind ("Disallow: /") keeps search engines out, whatever
     * the setting above says. It is read for Google's and Bing's crawlers, as
     * they read it: by the rules that name them, else by those for "*".
     */
    private static function robotsFile(): array
    {
        $path = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
        $path = $path === '' ? '/' : $path;
        $inFolder = $path !== '/';
        $sitemap = home_url('/wp-sitemap.xml');
        $files = [];

        foreach (self::domainRoots() as $root) {
            $real = realpath($root.'robots.txt');

            if (is_string($real) && is_file($real)) {
                $files[$real] = $root.'robots.txt';
            }
        }

        if ($files === [] && ! $inFolder) {
            return self::check('robots-file', 'Datei robots.txt', false, true, 'Im Webverzeichnis liegt keine eigene robots.txt: WordPress schreibt sie selbst – sobald Suchmaschinen zugelassen sind, mit der Adresse der Sitemap.');
        }

        if ($files === []) {
            $root = self::documentRoot('DOCUMENT_ROOT');

            return self::check('robots-file', 'Datei robots.txt', false, false, sprintf(
                'Der Shop liegt im Ordner %s seiner Domain, und dafür schreibt WordPress keine robots.txt%s. Die robots.txt der Domain sollte die Sitemap des Shops nennen: „Sitemap: %s“.',
                $path,
                $root !== null ? sprintf(' – im Wurzelordner der Domain (%s) liegt auch keine', $root) : '',
                $sitemap,
            ));
        }

        // A sitemap the shop's: at an address of the shop, whether named with http or https.
        $bare = static fn (string $address): string => strtolower((string) preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $address));
        $shop = $bare(home_url('/'));
        $found = [];
        $othersOut = false;

        foreach ($files as $real => $file) {
            // Search engines read the first 500 KiB of it.
            $text = (string) file_get_contents($real, false, null, 0, 500 * 1024);
            $closed = array_keys(array_filter(self::SEARCH_ENGINES, static fn (string $crawler): bool => RobotsFile::shutsOut($text, $path, $crawler)));
            $sitemaps = RobotsFile::sitemaps($text);

            if ($closed !== []) {
                $found[] = sprintf('Die Datei %s verbietet %s, den Shop zu lesen.', $file, self::listed($closed));
            } elseif ($sitemaps === []) {
                $found[] = sprintf('Die Datei %s nennt keine Sitemap.', $file);
            } elseif (array_filter($sitemaps, static fn (string $named): bool => str_starts_with($bare($named), $shop)) === []) {
                $found[] = sprintf('Die Datei %s nennt nicht die Sitemap des Shops.', $file);
            }

            $othersOut = $othersOut || RobotsFile::shutsOut($text, $path);
        }

        $one = count($files) === 1;

        if ($found !== []) {
            return self::check('robots-file', 'Datei robots.txt', false, false, implode(' ', $found).($inFolder
                ? sprintf(' Für einen Shop in einem Ordner seiner Domain (%s) schreibt WordPress keine robots.txt. Beim Hoster berichtigen – die Sitemap des Shops ist %s.', $path, $sitemap)
                : sprintf(' %s an Stelle der robots.txt, die WordPress schreibt. Beim Hoster löschen oder berichtigen – die Sitemap des Shops ist %s.', $one ? 'Sie steht' : 'Sie stehen', $sitemap)));
        }

        return self::check('robots-file', 'Datei robots.txt', false, true, sprintf(
            '%s Google und Bing dürfen den Shop lesen, und %s seine Sitemap.%s',
            $inFolder
                ? sprintf('Die Datei %s ist die robots.txt der Domain.', self::listed(array_values($files)))
                : sprintf($one ? 'Die Datei %s steht an Stelle der robots.txt, die WordPress schreibt.' : 'Die Dateien %s stehen an Stelle der robots.txt, die WordPress schreibt.', self::listed(array_values($files))),
            $one ? 'sie nennt' : 'sie nennen',
            $othersOut ? ($one ? ' Crawler ohne eigene Regeln sperrt sie aus.' : ' Crawler ohne eigene Regeln sperren sie aus.') : '',
        ));
    }

    /**
     * The folders a file at the root of the shop's domain is served from: the web
     * server's document root for the request at hand and, where the shop is the
     * domain's root, the installation – or, where WordPress lives in a folder of
     * its own, the folder above it (siteRoots()).
     *
     * @return list<string>
     */
    private static function domainRoots(): array
    {
        $roots = array_filter([self::documentRoot('DOCUMENT_ROOT')]);

        if (trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/') === '') {
            if (trim((string) wp_parse_url(site_url(), PHP_URL_PATH), '/') === '') {
                $roots[] = ABSPATH;
            }

            array_push($roots, ...self::siteRoots());
        }

        return array_values(array_unique(array_map(static fn (string $root): string => trailingslashit(wp_normalize_path($root)), $roots)));
    }

    private static function permalinks(): array
    {
        $ok = (string) get_option('permalink_structure') !== '';

        return self::check(
            'permalinks',
            'Lesbare Adressen',
            false,
            $ok,
            $ok
                ? 'Die Adressen sind lesbar, etwa /sticker/.'
                : 'Die Adressen bestehen aus Nummern (etwa /?page_id=12). Lesbare Adressen wie /sticker/ sagen Kunden und Suchmaschinen, was sie finden. Am besten vor dem Start „Beitragsname“ wählen: Die alten Adressen von Seiten und Beiträgen leitet WordPress dann weiter, ein Produkt nennt Suchmaschinen unter seiner alten Adresse die neue.',
            'Einstellungen „Permalinks“',
            admin_url('options-permalink.php'),
            'manage_options',
        );
    }

    /**
     * WordPress' own sample post and sample page, as a new installation publishes
     * them – in English, or in the site's language. Found by their address and
     * title, so a page that was given the same address and a text of its own is
     * left alone.
     */
    private static function sampleContent(): array
    {
        $titles = ['Hello world!', 'Sample Page'];
        $names = ['hello-world', 'sample-page'];

        // In the administration, WordPress speaks the account's language; the samples were written
        // in the site's. Their translations are read in both.
        $translate = static function () use (&$titles, &$names): void {
            array_push($titles, __('Hello world!'), __('Sample Page'));
            array_push($names, sanitize_title(_x('hello-world', 'Default post slug')), sanitize_title(__('sample-page')));
        };

        $translate();

        if (switch_to_locale(get_locale())) {
            $translate();
            restore_previous_locale();
        }

        $titles = array_values(array_unique($titles));
        $names = array_values(array_unique($names));

        $found = array_values(array_filter(get_posts([
            'post_type' => ['post', 'page'],
            'post_status' => 'publish',
            'post_name__in' => $names,
            'numberposts' => -1,
            'suppress_filters' => true,
        ]), static fn (WP_Post $post): bool => in_array($post->post_title, $titles, true)));

        $posts = array_filter($found, static fn (WP_Post $post): bool => $post->post_type === 'post');

        return self::check(
            'sample-content',
            'Beispielinhalte von WordPress',
            false,
            $found === [],
            $found === []
                ? 'Beispielbeitrag und Beispielseite von WordPress sind nicht veröffentlicht.'
                : sprintf(
                    'Noch veröffentlicht: %s. Suchmaschinen finden sie in der Sitemap. Bitte löschen oder in den Entwurf nehmen%s.',
                    self::listed(array_map(static fn (WP_Post $post): string => '„'.$post->post_title.'“', $found)),
                    $posts !== [] ? ' – ohne den Beitrag verschwindet auch seine Kategorie aus der Sitemap' : '',
                ),
            $posts !== [] ? 'Beiträge' : 'Seiten',
            admin_url($posts !== [] ? 'edit.php' : 'edit.php?post_type=page'),
            $posts !== [] ? 'edit_posts' : 'edit_pages',
        );
    }

    private static function updates(): array
    {
        require_once ABSPATH.'wp-admin/includes/class-wp-automatic-updater.php';

        // As WordPress decides it: switched off by AUTOMATIC_UPDATER_DISABLED, DISALLOW_FILE_MODS
        // or a plugin, for its core's security releases by WP_AUTO_UPDATE_CORE or a plugin (as
        // WordPress' own site health test reads them) – or a checkout of a version control system,
        // which it never updates.
        $updater = new \WP_Automatic_Updater();
        $off = $updater->is_disabled()
            || (defined('WP_AUTO_UPDATE_CORE') && WP_AUTO_UPDATE_CORE === false)
            || ! apply_filters('allow_minor_auto_core_updates', true)
            || $updater->is_vcs_checkout(ABSPATH);

        return self::check(
            'updates',
            'Automatische Sicherheitsupdates',
            false,
            ! $off,
            $off ? 'WordPress spielt Sicherheitsupdates nicht von selbst ein (abgeschaltet in wp-config.php – AUTOMATIC_UPDATER_DISABLED, DISALLOW_FILE_MODS oder WP_AUTO_UPDATE_CORE –, durch ein Plugin oder weil die Installation aus einer Versionsverwaltung stammt).' : 'WordPress spielt Sicherheitsupdates von selbst ein, soweit kein Plugin ein einzelnes zurückhält. Für Plugins lässt es sich je Plugin unter „Plugins“ einschalten.',
            'Plugins',
            admin_url('plugins.php'),
            'activate_plugins',
        );
    }

    private static function php(): array
    {
        $status = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $jit = is_array($status) && ! empty($status['jit']['on']);
        $risk = PHP_VERSION_ID < 80200 && $jit;

        return self::check(
            'php',
            'PHP-Version',
            false,
            ! $risk,
            $risk
                ? 'PHP '.PHP_VERSION.' mit eingeschaltetem JIT ist mit WooCommerce abgestürzt (siehe README). Beim Hoster PHP 8.3 wählen oder den JIT abschalten.'
                : 'PHP '.PHP_VERSION.(PHP_VERSION_ID < 80300 ? ' – empfohlen ist 8.3.' : '.'),
        );
    }

    private static function cron(): array
    {
        $late = 0;
        $schedule = _get_cron_array();

        foreach (is_array($schedule) ? $schedule : [] as $time => $events) {
            if (is_int($time) && $time < time() - HOUR_IN_SECONDS) {
                $late += count((array) $events);
            }
        }

        $ok = $late === 0;

        return self::check(
            'cron',
            'Geplante Aufgaben',
            false,
            $ok,
            $ok ? 'Geplante Aufgaben (E-Mails, Aufräumen, Updates) laufen pünktlich.' : sprintf('%d geplante Aufgaben sind über eine Stunde überfällig. WordPress führt sie nur bei Besuchen aus; beim Hoster einen Cronjob einrichten, der regelmäßig wp-cron.php aufruft.', $late),
        );
    }

    private static function privacy(): array
    {
        $changed = array_keys(array_filter(Defaults::PRIVACY, static fn (string $value, string $option): bool => (string) get_option($option) !== $value, ARRAY_FILTER_USE_BOTH));

        return self::check(
            'privacy',
            'Datenschutz-Voreinstellungen',
            false,
            $changed === [],
            $changed === [] ? 'Keine Profilbilder von Gravatar, keine Herkunftsmessung, keine Nutzungsdaten an WooCommerce.' : 'Geändert seit der Einrichtung: '.self::listed($changed).'. Dann gehört das in die Datenschutzerklärung.',
        );
    }
}
