<?php

namespace Stiqon\Shop\Launch;

/**
 * Administration → Stiqon → Go-Live-Prüfung: the checks of Checks, one row
 * each with what was found and where to put it right, and – while WooCommerce
 * announces the shop as coming soon – the button that opens it, which works
 * only when every required check is met.
 *
 * WooCommerce's own switch (Einstellungen → Sichtbarkeit der Website) still
 * opens the shop without asking; the page says so.
 */
final class Page
{
    public const SLUG = 'stiqon';

    /** The admin-post action that opens the shop. */
    public const OPEN = 'stiqon_open_shop';

    /** Who sees the checks and may open the shop: whoever runs the shop in WooCommerce. */
    private const CAPABILITY = 'manage_woocommerce';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_post_'.self::OPEN, [self::class, 'open']);
    }

    public static function url(array $arguments = []): string
    {
        return add_query_arg($arguments, admin_url('admin.php?page='.self::SLUG));
    }

    public static function menu(): void
    {
        add_menu_page('Go-Live-Prüfung', 'Stiqon', self::CAPABILITY, self::SLUG, [self::class, 'render'], 'dashicons-store', 56);
        add_submenu_page(self::SLUG, 'Go-Live-Prüfung', 'Go-Live-Prüfung', self::CAPABILITY, self::SLUG, [self::class, 'render']);
    }

    public static function render(): void
    {
        $checks = Checks::all();
        $required = array_values(array_filter($checks, static fn (array $check): bool => $check['required']));
        $recommended = array_values(array_filter($checks, static fn (array $check): bool => ! $check['required']));
        $open = count(array_filter($required, static fn (array $check): bool => ! $check['ok']));
        $ready = Checks::ready($checks);
        $announced = get_option('woocommerce_coming_soon') === 'yes';
        $result = isset($_GET['stiqon-opened']) && is_string($_GET['stiqon-opened']) ? sanitize_key($_GET['stiqon-opened']) : '';

        // On a phone the administration is 390 pixels wide: each point becomes a block of its
        // own instead of a table row that runs off the screen and over the button below.
        echo '<style>@media screen and (max-width: 782px) {',
            '.stiqon-launch-checks thead { display: none; }',
            '.stiqon-launch-checks, .stiqon-launch-checks tbody, .stiqon-launch-checks tr, .stiqon-launch-checks th, .stiqon-launch-checks td { display: block; width: auto; box-sizing: border-box; }',
            '.stiqon-launch-checks tr { padding: 8px 0; }',
            '.stiqon-launch-checks th, .stiqon-launch-checks td { padding: 4px 12px; }',
            '}</style>';
        echo '<div class="wrap stiqon-launch">';
        echo '<h1>Go-Live-Prüfung</h1>';
        echo '<p>Was vor der Eröffnung des Shops stehen muss – und was stehen sollte. Jeder Punkt sagt, was er gefunden hat und wo es sich ändern lässt. Die Prüfung läuft bei jedem Aufruf dieser Seite neu.</p>';

        // What the address says happened is believed only where the shop's state agrees: an old
        // bookmark with "stiqon-opened=yes" must not announce an opening that did not happen.
        if ($result === 'yes' && ! $announced) {
            echo '<div class="notice notice-success"><p><strong>Der Shop ist eröffnet.</strong> Besucher sehen ab jetzt den ganzen Shop.</p></div>';
        } elseif ($result === 'refused' && $announced && ! $ready) {
            echo '<div class="notice notice-error"><p><strong>Der Shop ist noch nicht eröffnet:</strong> Nicht alle Pflichtpunkte sind erfüllt.</p></div>';
        }

        echo '<h2>Pflicht</h2>';
        echo '<p>', match (true) {
            $ready => 'Alle Pflichtpunkte sind erfüllt.',
            $required === [] => 'Es gibt keine Pflichtpunkte zu prüfen: Ein Filter hat sie entfernt.',
            default => esc_html(sprintf('%d von %d Pflichtpunkten sind noch offen.', $open, count($required))),
        }, '</p>';
        self::table($required, 'Pflichtpunkte');

        echo '<h2>Empfehlungen</h2>';
        self::table($recommended, 'Empfehlungen');

        echo '<h2>Eröffnen</h2>';

        if (! $announced) {
            echo '<p>Der Shop ist geöffnet: Besucher sehen ihn ganz. Solange WooCommerce ihn als „Demnächst verfügbar“ ankündigt, lässt er sich hier eröffnen.</p>';
        } else {
            printf('<form method="post" action="%s">', esc_url(admin_url('admin-post.php')));
            printf('<input type="hidden" name="action" value="%s">', esc_attr(self::OPEN));
            wp_nonce_field(self::OPEN);

            if ($ready) {
                echo '<p>Alles Nötige steht. Nach dem Eröffnen sehen Besucher den ganzen Shop und können bestellen.</p>';
                echo '<p><button type="submit" class="button button-primary">Shop eröffnen</button></p>';
            } else {
                echo '<p id="stiqon-launch-why">Eröffnen lässt sich der Shop hier, sobald alle Pflichtpunkte erfüllt sind.</p>';
                echo '<p><button type="submit" class="button button-primary" disabled aria-describedby="stiqon-launch-why">Shop eröffnen</button></p>';
            }

            echo '</form>';
        }

        printf(
            '<p class="description">WooCommerces eigener Schalter unter <a href="%s">Einstellungen → Sichtbarkeit der Website</a> öffnet den Shop ohne diese Prüfung.</p>',
            esc_url(admin_url('admin.php?page=wc-settings&tab=site-visibility')),
        );

        echo '</div>';
    }

    /**
     * @param list<array{id: string, title: string, required: bool, ok: bool, detail: string, fix: ?array{label: string, url: string}}> $checks
     */
    private static function table(array $checks, string $caption): void
    {
        echo '<table class="widefat striped stiqon-launch-checks">';
        printf('<caption class="screen-reader-text">%s</caption>', esc_html($caption));
        echo '<thead><tr><th scope="col">Punkt</th><th scope="col">Stand</th><th scope="col">Befund</th><th scope="col"><span class="screen-reader-text">Ändern</span></th></tr></thead><tbody>';

        foreach ($checks as $check) {
            printf(
                '<tr data-check="%1$s" data-ok="%2$s"><th scope="row">%3$s</th><td style="white-space:nowrap">%4$s</td><td>%5$s</td><td>%6$s</td></tr>',
                esc_attr($check['id']),
                $check['ok'] ? 'yes' : 'no',
                esc_html($check['title']),
                $check['ok']
                    ? '<span class="dashicons dashicons-yes-alt" style="color:#007017" aria-hidden="true"></span> Erfüllt'
                    : '<span class="dashicons dashicons-warning" style="color:'.($check['required'] ? '#b32d2e' : '#996800').'" aria-hidden="true"></span> Offen',
                esc_html($check['detail']),
                self::fix($check['fix']),
            );
        }

        echo '</tbody></table>';
    }

    /**
     * The link to where a point is put right – for an account that may open
     * that page; a shop manager is told who can.
     *
     * @param ?array{label: string, url: string, capability?: string} $fix
     */
    private static function fix(?array $fix): string
    {
        if ($fix === null) {
            return '';
        }

        if (! current_user_can($fix['capability'] ?? self::CAPABILITY)) {
            return sprintf('<span class="description">%s – nur für Administratoren</span>', esc_html($fix['label']));
        }

        return sprintf('<a href="%s">%s</a>', esc_url($fix['url']), esc_html($fix['label']));
    }

    /**
     * Opens the shop (admin-post) – only for whoever runs it, only from the form
     * of this page, and only when every required check is met at this moment.
     */
    public static function open(): void
    {
        self::guard();

        wp_safe_redirect(self::url(['stiqon-opened' => self::openIfReady() ? 'yes' : 'refused']));
        exit;
    }

    /** Turns away whoever may not open the shop, and a request not sent from this page's form. */
    public static function guard(): void
    {
        if (! current_user_can(self::CAPABILITY)) {
            wp_die('Sie dürfen den Shop nicht eröffnen.', '', ['response' => 403]);
        }

        check_admin_referer(self::OPEN);
    }

    /**
     * Ends the announcement if every required check is met now. Whether the
     * shop was opened.
     */
    public static function openIfReady(): bool
    {
        if (! Checks::ready(Checks::all())) {
            return false;
        }

        update_option('woocommerce_coming_soon', 'no');

        return true;
    }
}
