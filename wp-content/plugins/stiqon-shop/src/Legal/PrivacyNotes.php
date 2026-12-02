<?php

namespace Stiqon\Shop\Legal;

/**
 * The note on how personal data is used, with a link to the privacy policy,
 * where a customer gives it: at the registration and at the checkout.
 * WooCommerce prints one in both places. Germanized takes both out, to put a
 * checkbox of its own in their place – at the registration only, and switched
 * off until the owner turns it on – so neither form said anything.
 *
 * The notes come back: WooCommerce's own sentences, which the owner words under
 * WooCommerce → Einstellungen → Konten & Datenschutz ("[privacy_policy]" there
 * becomes the link). Whoever switches Germanized's checkbox on gets that at
 * the registration instead, not both.
 */
final class PrivacyNotes
{
    /** Whether this request has drawn the note at the checkout or the page for paying an order. */
    private static bool $drawnAtCheckout = false;

    public static function register(): void
    {
        // After Germanized has set its template hooks (on init) and before any form
        // is drawn – including the parts of the checkout WooCommerce fetches anew
        // (wc-ajax, which answers on template_redirect).
        add_action('wp_loaded', [self::class, 'restore']);
    }

    public static function restore(): void
    {
        if (! function_exists('wc_registration_privacy_policy_text') || ! function_exists('wc_checkout_privacy_policy_text')) {
            return;
        }

        // Germanized also empties the text wherever it is asked for.
        remove_filter('woocommerce_get_privacy_policy_text', 'wc_gzd_template_empty_wc_privacy_policy_text', 999);

        if (! self::germanizedAsksAtRegistration() && has_action('woocommerce_register_form', 'wc_registration_privacy_policy_text') === false) {
            add_action('woocommerce_register_form', 'wc_registration_privacy_policy_text', 20);
        }

        if (has_action('woocommerce_checkout_terms_and_conditions', 'wc_checkout_privacy_policy_text') !== false) {
            return;
        }

        // Germanized draws the terms checkbox itself and fires WooCommerce's hook for the note
        // inside the checkbox's paragraph (its templates/checkout/terms.php). The note is a
        // <div>: there it would end the paragraph early and leave the checkbox outside its row,
        // where WooCommerce cannot put the checkbox's error next to it. So it goes right before.
        add_action('woocommerce_checkout_before_terms_and_conditions', [self::class, 'atCheckout'], 20);
        // The owner may switch that checkbox off, or leave it out of the page for paying an order
        // (Germanized → Checkboxen → „Allgemein“): then the note stands right before the order button.
        // Germanized moves what hangs here to just before its own button.
        add_action('woocommerce_review_order_before_submit', [self::class, 'atCheckout'], 20);
        add_action('woocommerce_pay_order_before_submit', [self::class, 'atCheckout'], 20);
    }

    /**
     * The note at the checkout or on the page for paying an order – once: the
     * terms checkbox comes first, so where it is drawn, the note stands beside it.
     */
    public static function atCheckout(): void
    {
        if (self::$drawnAtCheckout) {
            return;
        }

        self::$drawnAtCheckout = true;
        wc_checkout_privacy_policy_text();
    }

    /**
     * Whether the owner switched on Germanized's own checkbox for the registration
     * – on, and placed there: switched on for the checkout only, it leaves the
     * registration without either.
     */
    private static function germanizedAsksAtRegistration(): bool
    {
        if (! class_exists('WC_GZD_Legal_Checkbox_Manager')) {
            return false;
        }

        $checkbox = \WC_GZD_Legal_Checkbox_Manager::instance()->get_checkbox('privacy');

        return is_object($checkbox) && method_exists($checkbox, 'is_enabled') && method_exists($checkbox, 'get_locations')
            && $checkbox->is_enabled() && in_array('register', (array) $checkbox->get_locations(), true);
    }
}
