<?php

namespace Stiqon\Shop\Performance;

/**
 * The script of Germanized's withdrawal button is handed a link to support
 * while scripts are printed – on every page, though only the withdrawal form
 * loads the script. Germanized takes the link's address from WooCommerce's
 * mailer, and to answer, the mailer sets up every e-mail of the shop: some
 * five milliseconds and a dozen queries per page, for nothing.
 *
 * So Germanized's own method is called only where it will hand the script
 * anything: where one of the button's scripts is to be printed. It does all
 * the work as before. WooCommerce sets up the mailer when there is mail to
 * send, as it always does.
 */
final class WithdrawalScript
{
    private const CALLBACK = ['Vendidero\\OrderWithdrawalButton\\Package', 'localize_printed_scripts'];

    private const PRIORITY = 5;

    /** Where Germanized hands the script its data: in the head, and again before the closing tag. */
    private const HOOKS = ['wp_print_scripts', 'wp_print_footer_scripts'];

    public static function register(): void
    {
        // After Germanized has added its actions (while plugins load), before any script is printed.
        add_action('init', [self::class, 'guard'], 99);
    }

    public static function guard(): void
    {
        foreach (self::HOOKS as $hook) {
            // Should Germanized hand over its data another way, it is left to do so.
            if (has_action($hook, self::CALLBACK) !== self::PRIORITY) {
                continue;
            }

            remove_action($hook, self::CALLBACK, self::PRIORITY);
            add_action($hook, [self::class, 'localize'], self::PRIORITY);
        }
    }

    public static function localize(): void
    {
        if (self::queued()) {
            call_user_func(self::CALLBACK);
        }
    }

    /**
     * Whether a script of the withdrawal button is to be printed: its own, or
     * one that needs it. Germanized names its scripts "eu-owb-…".
     */
    private static function queued(): bool
    {
        if (wp_script_is('eu-owb-woocommerce')) {
            return true;
        }

        foreach (wp_scripts()->queue as $handle) {
            if (is_string($handle) && str_starts_with($handle, 'eu-owb-')) {
                return true;
            }
        }

        return false;
    }
}
