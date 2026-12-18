<?php
/**
 * Runs when the plugin is deleted in the administration – not when it is
 * merely switched off. It removes what the plugin keeps for itself: its
 * settings and caches, and the login brake's counts. What belongs to the shop
 * stays: products and their drawing settings, references, designs with their
 * media and occasions, orders.
 *
 * So does the note which of the plugin's defaults have been applied
 * (Setup\Defaults, "stiqon_shop_defaults_applied"): it is about the shop's own
 * settings. Without it, adding the plugin again – after a faulty update, say –
 * would quietly put back what the owner has changed since.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

// Which addresses the references and the designs taught WordPress (Content\References,
// Content\Designs), which areas the designs' media were made for (Content\Designs), the
// search index (Search\Index).
delete_option('stiqon_shop_rules');
delete_option('stiqon_shop_design_rules');
delete_option('stiqon_shop_design_media');
delete_transient('stiqon_search_index');

// Switching the plugin off has made WordPress forget /referenzen/ and /design/ already. Once
// more, for a plugin that was switched off without that – because its folder had gone missing, say.
flush_rewrite_rules(false);

// The login brake keeps one transient per address and per name at an address
// (Security\LoginThrottle), named by a hash: they are found by their prefix. (With a
// persistent object cache they live there instead, and expire within 15 minutes.)
global $wpdb;

$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
    $wpdb->esc_like('_transient_stiqon_login_').'%',
    $wpdb->esc_like('_transient_timeout_stiqon_login_').'%',
));
