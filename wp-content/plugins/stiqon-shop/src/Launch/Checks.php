<?php

namespace Stiqon\Shop\Launch;

use Stiqon\Shop\Content\Designs;
use Stiqon\Shop\Security\TwoFactorRequired;
use Stiqon\Shop\Setup\Defaults;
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
 *   fix       null, or ['label' => …, 'url' => …] for where to put it right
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

    /**
     * @return list<array{id: string, title: string, required: bool, ok: bool, detail: string, fix: ?array{label: string, url: string}}>
     */
    public static function all(): array
    {
        return [
            self::legalPages(),
            self::company(),
            self::bankDetails(),
            self::shipping(),
            self::deliveryTime(),
            self::exampleProducts(),
            self::exampleDesigns(),
            self::payment(),
            self::secondFactor(),
            self::https(),
            self::development(),
            self::searchEngines(),
            self::updates(),
            self::php(),
            self::cron(),
            self::privacy(),
        ];
    }

    private static function check(string $id, string $title, bool $required, bool $ok, string $detail, ?string $label = null, ?string $url = null): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'required' => $required,
            'ok' => $ok,
            'detail' => $detail,
            'fix' => $label !== null && $url !== null ? ['label' => $label, 'url' => $url] : null,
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

            if ($id <= 0 || get_post_status($id) !== 'publish') {
                $missing[] = $title;
            } elseif (Texts::isPlaceholder((string) get_post_field('post_content', $id))) {
                $placeholders[] = $title;
            }
        }

        $problems = [];

        $quoted = static fn (array $titles): array => array_map(static fn (string $title): string => "„{$title}“", $titles);

        if ($missing !== []) {
            $problems[] = 'Es fehlt oder ist nicht veröffentlicht: '.self::listed($quoted($missing)).'.';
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
        );
    }

    private static function company(): array
    {
        $fields = [
            'Straße' => (string) get_option('woocommerce_store_address'),
            'Ort' => (string) get_option('woocommerce_store_city'),
            'Postleitzahl' => (string) get_option('woocommerce_store_postcode'),
            'Absenderadresse der E-Mails' => (string) get_option('woocommerce_email_from_address'),
            'E-Mail-Adresse der Verwaltung' => (string) get_option('admin_email'),
        ];

        $open = [];

        foreach ($fields as $label => $value) {
            // "12345" is the example postcode: as a postcode it is no proof either way.
            if (trim($value) === '' || Texts::looksLikeExample($value) || ($label === 'Postleitzahl' && trim($value) === '12345')) {
                $open[] = $label;
            }
        }

        return self::check(
            'company',
            'Angaben zum Unternehmen',
            true,
            $open === [],
            $open === [] ? 'Anschrift und E-Mail-Adressen sind eingetragen.' : 'Noch leer oder ein Beispiel: '.self::listed($open).'.',
            'Allgemeine Einstellungen',
            admin_url('admin.php?page=wc-settings&tab=general'),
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
            foreach (['account_name', 'bank_name', 'iban', 'bic'] as $field) {
                if (Texts::looksLikeExample((string) ($account[$field] ?? ''))) {
                    return true;
                }
            }

            return trim((string) ($account['iban'] ?? '')) === '';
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
                default => 'Das eingetragene Konto ist ein Beispiel oder hat keine IBAN.',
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
        $term = taxonomy_exists('product_delivery_time') ? get_term((int) get_option('woocommerce_gzd_default_delivery_time'), 'product_delivery_time') : null;
        $name = $term instanceof WP_Term ? $term->name : '';
        $ok = $name !== '' && ! Texts::looksLikeExample($name);

        return self::check(
            'delivery-time',
            'Lieferzeit',
            true,
            $ok,
            $ok ? "Produkte ohne eigene Lieferzeit nennen „{$name}“." : ($name === '' ? 'Es ist keine Lieferzeit für alle Produkte eingestellt.' : "Noch das Beispiel „{$name}“."),
            'Germanized: Lieferzeiten',
            admin_url('admin.php?page=wc-settings&tab=germanized-shopmarks'),
        );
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
        );
    }

    /**
     * The local setup marks its example designs as it marks its products. A shop
     * that opened with them would show drawn placeholders in the register
     * "Design", with a note meant for developers below the list.
     */
    private static function exampleDesigns(): array
    {
        $count = count(get_posts([
            'post_type' => Designs::TYPE,
            'post_status' => 'publish',
            'meta_key' => '_stiqon_example',
            'fields' => 'ids',
            'numberposts' => -1,
            'suppress_filters' => true,
        ]));

        return self::check(
            'example-designs',
            'Beispieldesigns',
            true,
            $count === 0,
            $count === 0 ? 'Es sind keine Beispieldesigns mehr veröffentlicht.' : sprintf('%d Beispieldesigns aus der Entwicklung sind noch veröffentlicht. Bitte in den Entwurf nehmen oder löschen.', $count),
            'Designs',
            admin_url('edit.php?post_type='.Designs::TYPE),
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
        $fix = ['Benutzer', admin_url('users.php')];

        if (! TwoFactorRequired::available()) {
            return self::check('second-factor', 'Zweiter Faktor für alle Verwaltungskonten', true, false, 'Das Plugin „Two Factor“ ist nicht aktiv: Verwaltungskonten melden sich nur mit dem Passwort an.', 'Plugins', admin_url('plugins.php'));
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

        return self::check(
            'development',
            'Keine Spuren der Entwicklung',
            true,
            $problems === [],
            $problems === [] ? 'Die Installation ist für den Betrieb eingestellt.' : implode(' ', $problems),
        );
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
        );
    }

    private static function updates(): array
    {
        $off = (defined('AUTOMATIC_UPDATER_DISABLED') && AUTOMATIC_UPDATER_DISABLED)
            || (defined('WP_AUTO_UPDATE_CORE') && WP_AUTO_UPDATE_CORE === false)
            || (bool) apply_filters('automatic_updater_disabled', false);

        return self::check(
            'updates',
            'Automatische Sicherheitsupdates',
            false,
            ! $off,
            $off ? 'WordPress spielt Sicherheitsupdates nicht von selbst ein (AUTOMATIC_UPDATER_DISABLED oder WP_AUTO_UPDATE_CORE in wp-config.php).' : 'WordPress spielt Sicherheitsupdates von selbst ein. Für Plugins lässt es sich je Plugin unter „Plugins“ einschalten.',
            'Plugins',
            admin_url('plugins.php'),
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
