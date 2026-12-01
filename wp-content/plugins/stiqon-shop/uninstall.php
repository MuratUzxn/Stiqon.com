<?php
/**
 * Runs when the plugin is deleted in the administration – not when it is
 * merely switched off. It removes what the plugin keeps for itself: its
 * settings and caches, and the login brake's counts. What belongs to the shop
 * stays: products and their drawing settings, references, designs with their
 * media and occasions, orders.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

// Which defaults were applied once (Setup\Defaults), the address rules of the
// references (Content\References) and of the designs, which areas the designs'
// media were made for (Content\Designs), the search index (Search\Index).
delete_option('stiqon_shop_defaults_applied');
delete_option('stiqon_shop_rules');
delete_option('stiqon_shop_design_rules');
delete_option('stiqon_shop_design_media');
delete_transient('stiqon_search_index');

// The login brake keeps one transient per address and per name at an address
// (Security\LoginThrottle), named by a hash: they are found by their prefix. (With a
// persistent object cache they live there instead, and expire within 15 minutes.)
global $wpdb;

$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
    $wpdb->esc_like('_transient_stiqon_login_').'%',
    $wpdb->esc_like('_transient_timeout_stiqon_login_').'%',
));
