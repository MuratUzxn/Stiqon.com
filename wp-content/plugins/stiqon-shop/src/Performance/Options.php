<?php

namespace Stiqon\Shop\Performance;

/**
 * Settings that WordPress and the shop's plugins read on every request, each
 * with a query of its own: most of them do not exist – a plugin asks whether
 * something was ever set and is told no – and the rest are kept out of the
 * settings WordPress loads at once. Without an object cache that outlives the
 * request, nothing remembers either answer, so a page asked the database some
 * eighty times before it did anything of its own.
 *
 * prime() asks for all of them with one query, before Two Factor, Germanized
 * and WooCommerce are loaded. WordPress keeps the answers – a value, or that
 * there is none – exactly as each single read would have; every read still
 * goes through get_option() and its filters, and a setting created or changed
 * later in the request is read as before.
 *
 * Measured on WordPress 7.1, WooCommerce 11.3, Germanized 4.1, Mollie 8.2 and
 * Two Factor 0.17 over every kind of request: pages, the cart and checkout,
 * WooCommerce's calls from the browser and the REST API; in the
 * administration, the settings only it reads come along. A name that is no
 * longer read costs nothing but its place in the query; one an update adds is
 * read by itself, as before, until it is listed here.
 */
final class Options
{
    public const NAMES = [
        // WordPress: whom to tell when a plugin is deleted (Two Factor asks on every
        // request), the site's logo, and how to crop pictures.
        'uninstall_plugins',
        'site_logo',
        'medium_crop',
        'medium_large_crop',
        'large_crop',

        // WooCommerce: features, its order tables, pages, and what cart, checkout and account offer.
        'wc_feature_woocommerce_brands_enabled',
        'wc_feature_woocommerce_additional_variation_images_enabled',
        'woocommerce_custom_orders_table_data_sync_enabled',
        'woocommerce_custom_orders_table_background_sync_mode',
        'woocommerce_address_autocomplete_provider',
        'woocommerce_brand_permalink',
        'woocommerce_thumbnail_cropping',
        'woocommerce_shop_page_id',
        'woocommerce_cart_page_id',
        'woocommerce_checkout_page_id',
        'woocommerce_coming_soon_page_id',
        'woocommerce_myaccount_page_id',
        'woocommerce_terms_page_id',
        'woocommerce_refund_returns_page_id',
        'woocommerce_demo_store',
        'woocommerce_email_from_address',
        'woocommerce_pos_store_name',
        'wc_pending_batch_processes',
        'woocommerce_hooked_blocks_version',
        'woocommerce_analytics_uses_old_full_refund_data',
        'woocommerce_analytics_show_old_refund_data_tool',
        'woocommerce_show_marketplace_suggestions',
        'woocommerce_catalog_columns',
        'woocommerce_review_rating_required',
        'woocommerce_tax_total_display',
        'woocommerce_enable_delayed_account_creation',
        'woocommerce_enable_myaccount_registration',
        'woocommerce_registration_generate_username',
        'woocommerce_registration_generate_password',
        'woocommerce_enable_guest_checkout',
        'woocommerce_enable_signup_and_login_from_checkout',
        'woocommerce_enable_checkout_login_reminder',
        'woocommerce_enable_order_comments',
        'woocommerce_enable_shipping_calc',
        'woocommerce_ship_to_destination',
        'woocommerce_shipping_hide_rates_when_free',
        // Read alone until the administration first stores them.
        'woocommerce_gateway_order',
        'woocommerce_analytics_scheduled_import',
        'woocommerce_analytics_immediate_import',
        // The ways to pay WooCommerce brings: it reads their settings together, with
        // a query of their own for those that were never stored.
        'woocommerce_bacs_settings',
        'woocommerce_bacs_accounts',
        'woocommerce_cheque_settings',
        'woocommerce_cod_settings',
        'woocommerce_paypal_settings',

        // Germanized and its button for withdrawing from a contract. Not its legal
        // checkboxes (woocommerce_gzd_legal_checkboxes_settings): Germanized takes them
        // out of the cache right before it reads them, so asking ahead would read them twice.
        'woocommerce_gzd_checkout_validate_street_number',
        'woocommerce_gzd_enable_virtual_vat',
        'woocommerce_gzd_display_digital_delivery_time_text',
        'woocommerce_gzd_photovoltaic_systems_checkout_info',
        'woocommerce_gzd_display_checkout_unit_price_priority',
        'woocommerce_gzd_disable_instant_order_confirmation',
        'woocommerce_gzd_deposit_packaging_type_font_size',
        'woocommerce_gzd_has_legacy_cod_fee',
        'woocommerce_direct-debit_settings',
        'woocommerce_invoice_settings',
        'eu_owb_woocommerce_contact_email_address',

        // The e-mails WooCommerce and Germanized look up when they set them up.
        'woocommerce_customer_paid_for_order_settings',
        'woocommerce_customer_new_account_activation_settings',
        'woocommerce_customer_sepa_direct_debit_mandate_settings',
        'woocommerce_customer_verify_email_settings',
        'woocommerce_customer_withdrawal_request_received_settings',
        'woocommerce_customer_withdrawal_request_confirmed_settings',
        'woocommerce_customer_withdrawal_request_rejected_settings',
        'woocommerce_new_withdrawal_request_settings',
        'woocommerce_deleted_withdrawal_request_settings',

        // Mollie: its own settings, and one per payment method it knows. A method's
        // settings are stored – and then loaded with WordPress's own – once the
        // Mollie account offers it.
        'mollie-payments-for-woocommerce_debug',
        'mollie-payments-for-woocommerce_test_mode_enabled',
        'mollie-payments-for-woocommerce_live_api_key',
        'mollie-payments-for-woocommerce_api_switch',
        'mollie-payments-for-woocommerce_order_status_cancelled_payments',
        'mollie-payments-for-woocommerce_gatewayFeeLabel',
        'mollie-payments-for-woocommerce_profile_merchant_id',
        'mollie_components_backgroundColor',
        'mollie_express_orders_pending',
        'mollie_wc_is_phone_required_flag',
        'mollie_wc_gateway_alma_settings',
        'mollie_wc_gateway_applepay_settings',
        'mollie_wc_gateway_bancomatpay_settings',
        'mollie_wc_gateway_bancontact_settings',
        'mollie_wc_gateway_banktransfer_settings',
        'mollie_wc_gateway_belfius_settings',
        'mollie_wc_gateway_billie_settings',
        'mollie_wc_gateway_billink_settings',
        'mollie_wc_gateway_bizum_settings',
        'mollie_wc_gateway_blik_settings',
        'mollie_wc_gateway_creditcard_settings',
        'mollie_wc_gateway_directdebit_settings',
        'mollie_wc_gateway_eps_settings',
        'mollie_wc_gateway_giftcard_settings',
        'mollie_wc_gateway_googlepay_settings',
        'mollie_wc_gateway_ideal_settings',
        'mollie_wc_gateway_in3_settings',
        'mollie_wc_gateway_kbc_settings',
        'mollie_wc_gateway_klarna_settings',
        'mollie_wc_gateway_klarnapaylater_settings',
        'mollie_wc_gateway_klarnapaynow_settings',
        'mollie_wc_gateway_klarnasliceit_settings',
        'mollie_wc_gateway_mbway_settings',
        'mollie_wc_gateway_mealvoucher_settings',
        'mollie_wc_gateway_mobilepay_settings',
        'mollie_wc_gateway_multibanco_settings',
        'mollie_wc_gateway_mybank_settings',
        'mollie_wc_gateway_paybybank_settings',
        'mollie_wc_gateway_paypal_settings',
        'mollie_wc_gateway_paysafecard_settings',
        'mollie_wc_gateway_przelewy24_settings',
        'mollie_wc_gateway_riverty_settings',
        'mollie_wc_gateway_satispay_settings',
        'mollie_wc_gateway_swish_settings',
        'mollie_wc_gateway_trustly_settings',
        'mollie_wc_gateway_twint_settings',
        'mollie_wc_gateway_vipps_settings',
        'mollie_wc_gateway_voucher_settings',
        'mollie_wc_gateway_wero_settings',
    ];

    /**
     * Transients read on every request, the last on every page that lists
     * products. get_transient() reads a transient's value and its expiry
     * together; both are asked for here.
     */
    public const TRANSIENTS = [
        'woocommerce_gzd_hook_priorities',
        'filter_data-transient-version',
        'jetpack_connection_active_plugins_refresh',
        'wc_installing',
        'wc_block_product_filter_attribute_default_attribute',
        'wc_term_counts',
    ];

    public const SITE_TRANSIENTS = [
        'woocommerce_blocks_patterns',
    ];

    /**
     * Read one by one in the administration as well: on each of its pages, and
     * some on its calls to admin-ajax.php. Measured on the dashboard, the lists
     * of products, orders and plugins, a product, WooCommerce's settings and the
     * shop's own page – each of them read 28 to 48 settings alone.
     */
    public const ADMIN_NAMES = [
        // WordPress: whether an update of it failed or was put off, and whether its
        // database was just upgraded.
        'auto_core_update_failed',
        'dismissed_update_core',
        'db_upgraded',

        // WooCommerce: its tasks for setting up a shop, the helper of its marketplace,
        // what could not be saved with a product, and the footer of its pages.
        'woocommerce_task_list_hidden_lists',
        'woocommerce_task_list_completed_lists',
        'woocommerce_onboarding_profile',
        'woocommerce_admin_created_default_shipping_zones',
        'woocommerce_admin_customize_store_completed',
        'woocommerce_initial_installed_version',
        'woocommerce_notify_low_stock_amount',
        'woocommerce_settings_tax_recommendations_hidden',
        'woocommerce_helper_data',
        'woothemes_helper_master_key',
        'woocommerce_meta_box_errors',
        'woocommerce_admin_footer_text_rated',
        'wc_brands_show_description',
        // The connection to WordPress.com that WooCommerce brings along.
        'jetpack_offline_mode',
        'jetpack_private_options',
        'jetpack_sync_error_idc',
        'jetpack_connection_xmlrpc_verified_errors',

        // Germanized: whether to show each of its notes; the withdrawal button.
        '_wc_gzd_needs_update',
        '_wc_gzd_has_legal_news',
        '_wc_gzd_hide_legal_news_notice',
        '_wc_gzd_hide_template_outdated_notice',
        '_wc_gzd_hide_pro_notice',
        '_wc_gzd_hide_blocks_notice',
        '_wc_gzd_maybe_needs_block_update',
        '_wc_gzd_show_shipping_tax_excl_notice',
        'woocommerce_gzd_disable_notices',
        'woocommerce_gzd_is_oss_standalone_update',
        'woocommerce_gzd_is_ts_standalone_update',
        'woocommerce_gzd_is_shiptastic_standalone_update',
        'eu_owb_woocommerce_enable_additional_information',

        // Mollie: whether a key for testing is set, and what it tells its makers.
        'mollie-payments-for-woocommerce_test_api_key',
        'mollie_express_orphaned_payments',
        'mollie_tracks_first_test_payment_pending',
        'mollie_tracks_plugin_activated',

        // Two Factor: the ways to log in it offers.
        'two_factor_enabled_providers',
    ];

    /** Transients read on each page of the administration. */
    public const ADMIN_TRANSIENTS = [
        'woocommerce_activated_plugin',
        'woocommerce_marketplace_promotions_v2',
        'woocommerce_admin_settings_payments_has_providers_with_incentive',
        'wc_onboarding_active_task',
        'wc_tracks_blog_details',
        '_wc_activation_redirect',
        '_wc_gzd_setup_wizard_redirect',
        '_wc_gzd_activation_redirect',
        'as_is_ensure_recurring_actions_scheduled',
        'action_scheduler_last_pastdue_actions_check',
    ];

    /**
     * What WordPress knows of updates, for the numbers in the administration's
     * menu. These have no expiry; asking for one all the same costs nothing.
     */
    public const ADMIN_SITE_TRANSIENTS = [
        'update_core',
        'update_plugins',
        'update_themes',
    ];

    /**
     * Names as the database stores them.
     *
     * @param  bool  $transients  whether transients are among the settings – they are not where an object cache keeps them
     * @param  bool  $admin  whether those the administration reads are among them
     * @return list<string>
     */
    public static function names(bool $transients = true, bool $admin = false): array
    {
        $names = $admin ? [...self::NAMES, ...self::ADMIN_NAMES] : self::NAMES;

        if ($transients) {
            foreach ($admin ? [...self::TRANSIENTS, ...self::ADMIN_TRANSIENTS] : self::TRANSIENTS as $name) {
                array_push($names, "_transient_{$name}", "_transient_timeout_{$name}");
            }

            foreach ($admin ? [...self::SITE_TRANSIENTS, ...self::ADMIN_SITE_TRANSIENTS] : self::SITE_TRANSIENTS as $name) {
                array_push($names, "_site_transient_{$name}", "_site_transient_timeout_{$name}");
            }
        }

        return $names;
    }

    public static function prime(): void
    {
        // While WordPress installs or updates, get_option() reads past the caches
        // anyway. A network of sites keeps its site transients elsewhere.
        if (wp_installing() || is_multisite()) {
            return;
        }

        // The administration's pages and admin-ajax.php say what they are before
        // they load WordPress.
        wp_prime_option_caches(self::names(! wp_using_ext_object_cache(), is_admin()));
    }
}
