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
 * WooCommerce's calls from the browser and the REST API. A name that is no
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
     * Names as the database stores them.
     *
     * @param  bool  $transients  whether transients are among the settings – they are not where an object cache keeps them
     * @return list<string>
     */
    public static function names(bool $transients = true): array
    {
        $names = self::NAMES;

        if ($transients) {
            foreach (self::TRANSIENTS as $name) {
                array_push($names, "_transient_{$name}", "_transient_timeout_{$name}");
            }

            foreach (self::SITE_TRANSIENTS as $name) {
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

        wp_prime_option_caches(self::names(! wp_using_ext_object_cache()));
    }
}
