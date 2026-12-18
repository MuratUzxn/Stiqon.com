<?php
/**
 * The theme has templates for pages that must exist under fixed addresses. When
 * one is missing, the administration has to say so, and links to it fall back to
 * the plain address instead of pointing nowhere in particular.
 *
 *   tools/dev/wp.sh eval-file tests/integration/setup-problems.php
 */

$page = get_page_by_path('flyer');
$problems = [];

if (! $page instanceof WP_Post) {
    WP_CLI::error('The page "flyer" does not exist; the setup script should have created it.');
}

try {
    wp_update_post(['ID' => $page->ID, 'post_status' => 'draft']);

    $reported = stiqon_setup_problems();

    if (count($reported) !== 1 || ! str_contains($reported[0], 'Flyer')) {
        $problems[] = 'With the page "flyer" withdrawn, the theme reports: '.($reported === [] ? 'nothing' : implode(' | ', $reported));
    }

    if (stiqon_page_url('flyer') !== home_url('/flyer/')) {
        $problems[] = 'The link to a missing page is not the plain address but '.stiqon_page_url('flyer');
    }
} finally {
    wp_update_post(['ID' => $page->ID, 'post_status' => 'publish']);
}

if (stiqon_setup_problems() !== []) {
    $problems[] = 'With the page back, the theme still reports: '.implode(' | ', stiqon_setup_problems());
}

if (stiqon_page_url('flyer') !== get_permalink($page->ID)) {
    $problems[] = 'The link to the page is not its own address.';
}

// WooCommerce makes cart and checkout as pages of blocks; the theme draws the
// classic ones. A page that is (still, or again) built from the block is reported.
$cart = wc_get_page_id('cart');
$content = (string) get_post_field('post_content', $cart);

try {
    wp_update_post(['ID' => $cart, 'post_content' => '<!-- wp:woocommerce/cart --><div class="wp-block-woocommerce-cart alignwide is-loading"></div><!-- /wp:woocommerce/cart -->']);

    $reported = stiqon_setup_problems();

    if (count($reported) !== 1 || ! str_contains($reported[0], '[woocommerce_cart]')) {
        $problems[] = 'With the cart page built from the block, the theme reports: '.($reported === [] ? 'nothing' : implode(' | ', $reported));
    }
} finally {
    wp_update_post(['ID' => $cart, 'post_content' => wp_slash($content)]);
}

if (stiqon_setup_problems() !== []) {
    $problems[] = 'With the classic cart page back, the theme still reports: '.implode(' | ', stiqon_setup_problems());
}

// WooCommerce keeps the number of its account page in its settings, whatever became of the page. While no
// visitor can open it, the header leaves the account out and WooCommerce's own links to it lead nowhere:
// the theme says so, naming the page – or, for a number no post has, saying it is gone.
$account = get_post(wc_get_page_id('myaccount'));

if (! $account instanceof WP_Post) {
    WP_CLI::error('WooCommerce has no account page; the setup script should have created it.');
}

foreach (['a draft' => ['post_status' => 'draft'], 'private' => ['post_status' => 'private'], 'behind a password' => ['post_password' => 'probe']] as $state => $change) {
    try {
        wp_update_post(['ID' => $account->ID] + $change);

        $reported = stiqon_setup_problems();

        if (count($reported) !== 1 || ! str_contains($reported[0], "„{$account->post_title}“")) {
            $problems[] = "With the account page {$state}, the theme reports: ".($reported === [] ? 'nothing' : implode(' | ', $reported));
        }

        if (stiqon_account_url() !== null) {
            $problems[] = "With the account page {$state}, the header still offers it.";
        }
    } finally {
        wp_update_post(['ID' => $account->ID, 'post_status' => $account->post_status, 'post_password' => $account->post_password]);
    }
}

try {
    update_option('woocommerce_myaccount_page_id', 999999999);

    $reported = stiqon_setup_problems();

    if (count($reported) !== 1 || ! str_contains($reported[0], 'gibt es nicht mehr')) {
        $problems[] = 'With the account page gone, the theme reports: '.($reported === [] ? 'nothing' : implode(' | ', $reported));
    }
} finally {
    update_option('woocommerce_myaccount_page_id', $account->ID);
}

if (stiqon_setup_problems() !== [] || stiqon_account_url() !== get_permalink($account->ID)) {
    $problems[] = 'With the account page back, the theme still reports: '.implode(' | ', stiqon_setup_problems()).' – and offers '.var_export(stiqon_account_url(), true);
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('A missing page, a cart or checkout built from blocks and an account page no visitor can open are reported, and only while that is so.');
