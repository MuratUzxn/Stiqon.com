<?php

namespace Stiqon\Shop\Cockpit;

use Automattic\WooCommerce\Utilities\OrderUtil;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Stiqon\Shop\Search\Index;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_User_Query;

/**
 * The shop's figures for the KROQUS Cockpit, the dashboard its owner keeps an
 * eye on the shop with: orders and what they were worth, what waits to be
 * shipped or paid for, filled carts and customer accounts. Counts and sums
 * only – no name, address, e-mail or single order leaves the shop this way.
 *
 * The cockpit asks every five minutes and shows the token STIQON_COCKPIT_TOKEN
 * (see Token). As long as the shop has none, the address answers only that the
 * report is switched off.
 *
 * What counts as an order follows WooCommerce's own reports (Analytics) as they
 * come: every order except those whose payment is pending, failed or cancelled.
 * Days are calendar days in the shop's time zone (Einstellungen › Allgemein),
 * which the answer names.
 *
 * WooCommerce keeps orders in tables of its own (HPOS) or, as it used to, as
 * posts. A new shop gets the tables the first time someone opens the admin
 * area, if no order exists yet and no plugin speaks against it; set up with
 * WP-CLI alone, as tools/dev/setup-wordpress.sh does, it keeps posts until
 * then. The report reads either, with the same queries under other names.
 */
final class Report
{
    public const REST_ROUTE = '/cockpit';

    /** Name of the constant, or of the variable in the environment, that holds the token. */
    public const TOKEN = 'STIQON_COCKPIT_TOKEN';

    /** Days the answer lists one by one, today the last of them. The names in the answer say 30 as well. */
    public const DAYS = 30;

    /**
     * Statuses of orders that count nowhere: WooCommerce Analytics leaves out
     * the first three by default; the others belong to orders not placed yet –
     * a checkout under way, a draft – or thrown away.
     */
    private const NOT_PLACED = ['wc-pending', 'wc-failed', 'wc-cancelled', 'wc-checkout-draft', 'auto-draft', 'draft', 'trash'];

    /** Sessions read at most to count carts: far more than a shop this size has, and the work stays bounded. */
    private const SESSIONS = 20000;

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'route']);
    }

    public static function route(): void
    {
        register_rest_route(Index::REST_NAMESPACE, self::REST_ROUTE, [
            'methods' => 'GET',
            'callback' => [self::class, 'respond'],
            'permission_callback' => [self::class, 'admit'],
        ]);
    }

    public static function admit(WP_REST_Request $request): bool|WP_Error
    {
        $token = Token::configured(self::TOKEN);

        if ($token === null) {
            return new WP_Error(
                'stiqon_cockpit_off',
                'Der Bericht für das Cockpit ist ausgeschaltet: Im Shop ist kein Token mit mindestens 32 Zeichen eingerichtet (STIQON_COCKPIT_TOKEN).',
                ['status' => 503],
            );
        }

        if (! Token::matches($token, Token::presented((string) $request->get_header('authorization')))) {
            return new WP_Error('stiqon_cockpit_token', 'Das Token fehlt oder stimmt nicht.', ['status' => 401]);
        }

        return true;
    }

    public static function respond(): WP_REST_Response|WP_Error
    {
        // The route outlives WooCommerce, as WordPress leaves the plugin on after a failed update.
        if (! function_exists('get_woocommerce_currency') || ! class_exists(OrderUtil::class)) {
            return new WP_Error('stiqon_cockpit_woocommerce', 'WooCommerce ist ausgeschaltet.', ['status' => 503]);
        }

        try {
            $figures = self::figures(new DateTimeImmutable('now', new DateTimeZone('UTC')));
        } catch (RuntimeException $problem) {
            return new WP_Error('stiqon_cockpit_query', $problem->getMessage(), ['status' => 500]);
        }

        $response = new WP_REST_Response($figures);
        // Figures for one reader: nothing on the way may keep them for the next.
        $response->header('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * The answer: what the README lists under "Cockpit", and nothing else.
     *
     * @return array<string, mixed>
     */
    public static function figures(DateTimeImmutable $now): array
    {
        global $wpdb;

        $zone = wp_timezone();
        $storage = self::storage();
        ['from' => $from, 'id' => $id, 'type' => $type, 'status' => $status, 'created' => $created, 'parent' => $parent] = $storage;
        $notPlaced = implode(', ', array_fill(0, count(self::NOT_PLACED), '%s'));
        $since = Days::start($zone, $now, self::DAYS)->format('Y-m-d H:i:s');
        [$orderTotal, $orderJoin] = $storage['total']('o');
        [$refundTotal, $refundJoin] = $storage['total']('r');

        // Summed up per hour in UTC; Days::of() puts each hour on the shop's day.
        // A refund lowers the revenue in the hour it was made, if its order counts.
        $hours = array_merge(
            self::rows($wpdb->prepare(
                "SELECT DATE_FORMAT(o.{$created}, '%%Y-%%m-%%d %%H') AS hour, COUNT(*) AS orders, SUM({$orderTotal}) AS revenue
                FROM {$from} AS o {$orderJoin}
                WHERE o.{$type} = 'shop_order' AND o.{$status} NOT IN ({$notPlaced}) AND o.{$created} >= %s
                GROUP BY 1",
                [...self::NOT_PLACED, $since],
            )),
            self::rows($wpdb->prepare(
                "SELECT DATE_FORMAT(r.{$created}, '%%Y-%%m-%%d %%H') AS hour, 0 AS orders, SUM({$refundTotal}) AS revenue
                FROM {$from} AS r JOIN {$from} AS o ON o.{$id} = r.{$parent} {$refundJoin}
                WHERE r.{$type} = 'shop_order_refund' AND o.{$type} = 'shop_order' AND o.{$status} NOT IN ({$notPlaced}) AND r.{$created} >= %s
                GROUP BY 1",
                [...self::NOT_PLACED, $since],
            )),
        );

        $last24Hours = self::value($wpdb->prepare(
            "SELECT COUNT(*) FROM {$from} AS o WHERE o.{$type} = 'shop_order' AND o.{$status} NOT IN ({$notPlaced}) AND o.{$created} >= %s",
            [...self::NOT_PLACED, $now->modify('-24 hours')->format('Y-m-d H:i:s')],
        ));

        // Paid and waiting to be shipped, and waiting for the money (a bank transfer, say).
        $open = array_column(self::rows(
            "SELECT o.{$status} AS status, COUNT(*) AS orders FROM {$from} AS o
            WHERE o.{$type} = 'shop_order' AND o.{$status} IN ('wc-processing', 'wc-on-hold') GROUP BY 1",
        ), 'orders', 'status');

        $days = Days::of($hours, $zone, $now, self::DAYS);

        return [
            'generatedAt' => $now->format(DATE_ATOM),
            'timezone' => $zone->getName(),
            'currency' => get_woocommerce_currency(),
            'orders' => [
                'last24Hours' => (int) $last24Hours,
                'last30Days' => array_sum(array_column($days, 'orders')),
                'processing' => (int) ($open['wc-processing'] ?? 0),
                'onHold' => (int) ($open['wc-on-hold'] ?? 0),
            ],
            // With VAT and shipping, less refunds: what customers paid.
            'revenue' => ['last30Days' => round(array_sum(array_column($days, 'revenue')), 2)],
            'customers' => [
                'accounts' => self::customers(null),
                'new30Days' => self::customers($since),
            ],
            'carts' => ['active' => self::carts($now)],
            'days' => $days,
        ];
    }

    /**
     * Where the orders are and what their columns are called there. "total"
     * gives, for a table alias, the expression of an order's total and the
     * join that brings it: a column of WooCommerce's own table, or the meta
     * field "_order_total" of a post. A refund's total is negative in both.
     *
     * @return array{from: string, id: string, type: string, status: string, created: string, parent: string, total: callable(string): array{string, string}}
     */
    private static function storage(): array
    {
        global $wpdb;

        if (OrderUtil::custom_orders_table_usage_is_enabled()) {
            return [
                'from' => $wpdb->prefix.'wc_orders',
                'id' => 'id',
                'type' => 'type',
                'status' => 'status',
                'created' => 'date_created_gmt',
                'parent' => 'parent_order_id',
                'total' => static fn (string $alias): array => ["{$alias}.total_amount", ''],
            ];
        }

        return [
            'from' => $wpdb->posts,
            'id' => 'ID',
            'type' => 'post_type',
            'status' => 'post_status',
            'created' => 'post_date_gmt',
            'parent' => 'post_parent',
            'total' => static fn (string $alias): array => [
                "{$alias}_total.meta_value",
                "LEFT JOIN {$wpdb->postmeta} AS {$alias}_total ON {$alias}_total.post_id = {$alias}.ID AND {$alias}_total.meta_key = '_order_total'",
            ],
        ];
    }

    /**
     * Customer accounts: all of them, or those opened since a time. The time is
     * given in UTC, as WordPress keeps the date an account was opened.
     */
    private static function customers(?string $since): int
    {
        $query = ['role' => 'customer', 'number' => 1, 'fields' => 'ID', 'count_total' => true];

        if ($since !== null) {
            $query['date_query'] = [['column' => 'user_registered', 'after' => $since, 'inclusive' => true]];
        }

        return (new WP_User_Query($query))->get_total();
    }

    /**
     * Carts with something in them, in sessions that have not run out yet.
     * WooCommerce keeps a session for two days after the last visit – a week
     * for a customer who is logged in –, and an order empties its cart: what
     * is left is what nobody has ordered (yet).
     */
    private static function carts(DateTimeImmutable $now): int
    {
        global $wpdb;

        $sessions = self::column($wpdb->prepare(
            "SELECT session_value FROM {$wpdb->prefix}woocommerce_sessions WHERE session_expiry > %d LIMIT %d",
            [$now->getTimestamp(), self::SESSIONS],
        ));

        $filled = 0;

        foreach ($sessions as $session) {
            // WooCommerce's own data, read as data only: no object comes to life on the way.
            $data = is_string($session) ? @unserialize($session, ['allowed_classes' => false]) : false;
            $cart = is_array($data) ? ($data['cart'] ?? null) : null;
            $cart = is_string($cart) ? @unserialize($cart, ['allowed_classes' => false]) : $cart;

            if (is_array($cart) && $cart !== []) {
                $filled++;
            }
        }

        return $filled;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rows(string $query): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($query, ARRAY_A);
        self::refused();

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * @return list<mixed>
     */
    private static function column(string $query): array
    {
        global $wpdb;

        $values = $wpdb->get_col($query);
        self::refused();

        return array_values($values);
    }

    private static function value(string $query): mixed
    {
        global $wpdb;

        $value = $wpdb->get_var($query);
        self::refused();

        return $value;
    }

    /**
     * Stops the report when the database refused a query: a figure left at zero
     * would look like a quiet day. WordPress writes what the database said into
     * the shop's error log; the answer does not repeat it.
     */
    private static function refused(): void
    {
        global $wpdb;

        if ($wpdb->last_error !== '') {
            throw new RuntimeException('Die Datenbank des Shops hat eine Abfrage des Berichts abgelehnt. Was sie meldet, steht im Fehlerprotokoll des Shops.');
        }
    }
}
