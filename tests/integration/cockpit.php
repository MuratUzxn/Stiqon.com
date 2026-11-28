<?php
/**
 * The report the KROQUS Cockpit reads (src/Cockpit/Report.php in the plugin):
 * it opens only with the token, counts what the README says it counts, and
 * carries counts and sums only.
 *
 *   tools/dev/wp.sh eval-file tests/integration/cockpit.php
 *
 * The site may hold orders already – the browser tests buy things. So this
 * reads the report first, adds orders, an account and carts of its own,
 * compares what changed, and removes what it added.
 */

use Stiqon\Shop\Cockpit\Report;
use Stiqon\Shop\Cockpit\Token;

require_once ABSPATH.'wp-admin/includes/user.php';

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

$ask = static function (?string $authorization): WP_REST_Response {
    $request = new WP_REST_Request('GET', '/'.Stiqon\Shop\Search\Index::REST_NAMESPACE.Report::REST_ROUTE);

    if ($authorization !== null) {
        $request->set_header('Authorization', $authorization);
    }

    return rest_do_request($request);
};

$code = static fn (WP_REST_Response $response): mixed => is_array($response->get_data()) ? ($response->get_data()['code'] ?? null) : null;

// A site whose wp-config.php sets a token is asked with that one; otherwise the
// shop starts without any, and the report has to stay shut until it gets one.
if (defined(Report::TOKEN)) {
    $token = (string) constant(Report::TOKEN);
} else {
    putenv(Report::TOKEN);
    $off = $ask('Bearer '.str_repeat('a', 64));
    $expect($off->get_status() === 503 && $code($off) === 'stiqon_cockpit_off', 'Without a token in the shop the report does not say that it is switched off, but answers '.$off->get_status().'.');

    $short = str_repeat('a', Token::MINIMUM - 1);
    putenv(Report::TOKEN.'='.$short);
    $expect($ask('Bearer '.$short)->get_status() === 503, 'The report opens with a token shorter than '.Token::MINIMUM.' characters.');

    $token = wp_generate_password(48, false);
    putenv(Report::TOKEN.'='.$token);
}

$wrong = [
    'no header' => null,
    'an empty header' => '',
    '"Bearer" alone' => 'Bearer',
    'a token one character longer' => 'Bearer '.$token.'x',
    'the token without "Bearer"' => $token,
    'the token as a password (Basic)' => 'Basic '.base64_encode('admin:'.$token),
];

foreach ($wrong as $what => $header) {
    $refused = $ask($header);
    $expect($refused->get_status() === 401 && $code($refused) === 'stiqon_cockpit_token', "The report answers {$refused->get_status()} to {$what}, not 401.");
}

$read = static function () use ($ask, $token, $expect): array {
    $response = $ask('Bearer '.$token);
    $expect($response->get_status() === 200, 'With the token the report answers '.$response->get_status().': '.wp_json_encode($response->get_data()));
    $expect(($response->get_headers()['Cache-Control'] ?? null) === 'no-store', 'A cache on the way may keep the report.');

    return is_array($response->get_data()) ? $response->get_data() : [];
};

$before = $read();

global $wpdb;

$zone = wp_timezone();
$now = new DateTimeImmutable('now', $zone);
$today = $now->format('Y-m-d');
$threeDaysAgo = $now->setTime(12, 0)->modify('-3 days');
$marker = 'cockpit-probe-'.strtolower(wp_generate_password(8, false));
$email = "{$marker}@example.test";
$orders = [];
$customer = 0;

$place = static function (string $status, float $total, float $tax, DateTimeImmutable $at) use (&$orders, $email, $marker): WC_Order {
    $order = new WC_Order();
    $order->set_status($status);
    $order->set_currency(get_woocommerce_currency());
    $order->set_billing_email($email);
    $order->set_billing_last_name($marker);
    $order->set_cart_tax($tax);
    $order->set_total($total);
    $order->set_date_created($at->getTimestamp());
    $order->save();
    $orders[] = $order;

    return $order;
};

$session = static function (string $key, array $cart, int $expiry) use ($wpdb, $email): void {
    // As WooCommerce keeps a session (WC_Session_Handler::save_data()): each value serialized on its own, then the whole.
    $wpdb->insert($wpdb->prefix.'woocommerce_sessions', [
        'session_key' => $key,
        'session_value' => maybe_serialize(['cart' => maybe_serialize($cart), 'customer' => maybe_serialize(['email' => $email])]),
        'session_expiry' => $expiry,
    ]);
};

try {
    $place('processing', 23.80, 3.80, $now);
    $place('on-hold', 10.00, 1.60, $threeDaysAgo);
    $place('completed', 50.00, 7.98, $now->modify('-40 days'));
    $refunded = $place('completed', 30.00, 4.79, $now);
    // Not placed: payment pending, failed or cancelled, a checkout under way.
    foreach (['pending', 'failed', 'cancelled', 'checkout-draft'] as $status) {
        $place($status, 99.00, 15.81, $now);
    }

    $refund = wc_create_refund(['order_id' => $refunded->get_id(), 'amount' => 5.00, 'reason' => 'Prüfung des Cockpit-Berichts']);
    $expect($refund instanceof WC_Order_Refund, 'WooCommerce made no refund: '.($refund instanceof WP_Error ? $refund->get_error_message() : 'no reason given'));

    if ($refund instanceof WC_Order_Refund) {
        $orders[] = $refund;
    }

    $customer = wp_insert_user(['user_login' => $marker, 'user_email' => $email, 'user_pass' => wp_generate_password(24), 'role' => 'customer']);
    $expect(is_int($customer), 'WordPress made no customer account: '.($customer instanceof WP_Error ? $customer->get_error_message() : ''));

    $session("{$marker}-filled", ['line' => ['product_id' => 1, 'quantity' => 2]], time() + HOUR_IN_SECONDS);
    $session("{$marker}-empty", [], time() + HOUR_IN_SECONDS);
    $session("{$marker}-expired", ['line' => ['product_id' => 1, 'quantity' => 1]], time() - MINUTE_IN_SECONDS);

    $after = $read();

    $figure = static fn (array $report, string $part, string $name): float => (float) (is_array($report[$part] ?? null) ? ($report[$part][$name] ?? 0) : 0);
    $change = static fn (array $path): float => $figure($after, ...$path) - $figure($before, ...$path);
    $day = static function (array $report, string $date): array {
        foreach ((array) ($report['days'] ?? []) as $entry) {
            if (is_array($entry) && ($entry['day'] ?? null) === $date) {
                return $entry;
            }
        }

        return ['orders' => 0, 'revenue' => 0];
    };
    $dayChange = static fn (string $date, string $key): float => (float) $day($after, $date)[$key] - (float) $day($before, $date)[$key];
    $same = static fn (float $value, float $expected): bool => abs($value - $expected) < 0.005;

    $expect($same($change(['orders', 'last24Hours']), 2), 'Orders in the last 24 hours went up by '.$change(['orders', 'last24Hours']).', not by 2 (one being worked on, one completed).');
    $expect($same($change(['orders', 'last30Days']), 3), 'Orders in the last 30 days went up by '.$change(['orders', 'last30Days']).', not by 3: one 40 days old or one not placed was counted, or one missed.');
    $expect($same($change(['orders', 'processing']), 1), 'Orders being worked on went up by '.$change(['orders', 'processing']).', not by 1.');
    $expect($same($change(['orders', 'onHold']), 1), 'Orders on hold went up by '.$change(['orders', 'onHold']).', not by 1.');
    $expect($same($change(['revenue', 'last30Days']), 58.80), 'The revenue of 30 days went up by '.$change(['revenue', 'last30Days']).', not by 58.80 (23.80 + 10.00 + 30.00 less a refund of 5.00).');
    $expect($same($dayChange($today, 'orders'), 2) && $same($dayChange($today, 'revenue'), 48.80), "Today ({$today}) went up by ".$dayChange($today, 'orders').' orders and '.$dayChange($today, 'revenue').', not by 2 and 48.80.');
    $expect($same($dayChange($threeDaysAgo->format('Y-m-d'), 'orders'), 1) && $same($dayChange($threeDaysAgo->format('Y-m-d'), 'revenue'), 10.00), 'The order of three days ago is not on its day.');
    $expect($same($change(['customers', 'accounts']), 1) && $same($change(['customers', 'new30Days']), 1), 'A new customer account is not counted, or not as new.');
    $expect($same($change(['carts', 'active']), 1), 'Filled carts went up by '.$change(['carts', 'active']).', not by 1: an empty or an expired one was counted.');

    // What the answer holds: the parts the README lists, the shop's days, and not one word about a customer.
    $expect(array_keys($after) === ['generatedAt', 'timezone', 'currency', 'orders', 'revenue', 'customers', 'carts', 'days'], 'The report holds other parts than the README lists: '.implode(', ', array_keys($after)).'.');
    $expect(count((array) ($after['days'] ?? [])) === Report::DAYS && ($day($after, $today)['day'] ?? null) === $today && (end($after['days'])['day'] ?? null) === $today, 'The report does not list '.Report::DAYS.' days ending today in the shop\'s time zone.');
    $expect(($after['timezone'] ?? null) === $zone->getName() && ($after['currency'] ?? null) === get_woocommerce_currency(), 'The report names another time zone or currency than the shop has.');

    foreach ((array) ($after['days'] ?? []) as $entry) {
        $expect(is_array($entry) && array_keys($entry) === ['day', 'orders', 'revenue'], 'A day of the report holds more than its date, orders and revenue: '.wp_json_encode($entry));
    }

    $written = (string) wp_json_encode($after);
    $expect(! str_contains($written, $marker) && ! str_contains($written, '@'), 'The report names a customer: '.$written);
} finally {
    foreach (array_reverse($orders) as $added) {
        $added->delete(true);
    }

    if (is_int($customer) && $customer > 0) {
        wp_delete_user($customer);
    }

    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}woocommerce_sessions WHERE session_key LIKE %s", $wpdb->esc_like($marker).'%'));
}

// Everything it added is gone again, and so is its trace in the figures.
$cleaned = $read();

foreach (['orders', 'revenue', 'customers', 'carts'] as $part) {
    $expect(($cleaned[$part] ?? null) == ($before[$part] ?? null), "After the check the report's {$part} are not what they were before it.");
}

if (! defined(Report::TOKEN)) {
    putenv(Report::TOKEN);
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

$storage = Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'in WooCommerce\'s order tables' : 'as posts';
WP_CLI::success("The report for the cockpit opens only with its token and counts orders (kept {$storage}), revenue, accounts and carts as it says.");
