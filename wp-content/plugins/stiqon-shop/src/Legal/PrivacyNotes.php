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

        // Germanized draws the terms checkbox itself and fires WooCommerce's hook for the note
        // inside the checkbox's paragraph (its templates/checkout/terms.php). The note is a
        // <div>: there it would end the paragraph early and leave the checkbox outside its row,
        // where WooCommerce cannot put the checkbox's error next to it. So it goes right before.
        if (has_action('woocommerce_checkout_terms_and_conditions', 'wc_checkout_privacy_policy_text') === false
            && has_action('woocommerce_checkout_before_terms_and_conditions', 'wc_checkout_privacy_policy_text') === false) {
            add_action('woocommerce_checkout_before_terms_and_conditions', 'wc_checkout_privacy_policy_text', 20);
        }
    }

    /** Whether the owner switched on Germanized's own checkbox for the registration. */
    private static function germanizedAsksAtRegistration(): bool
    {
        if (! class_exists('WC_GZD_Legal_Checkbox_Manager')) {
            return false;
        }

        $checkbox = \WC_GZD_Legal_Checkbox_Manager::instance()->get_checkbox('privacy');

        return is_object($checkbox) && method_exists($checkbox, 'is_enabled') && $checkbox->is_enabled();
    }
}
