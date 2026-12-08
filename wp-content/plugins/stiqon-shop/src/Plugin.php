<?php

namespace Stiqon\Shop;

/**
 * Entry point of the plugin: wires its parts into WordPress.
 */
final class Plugin
{
    public const VERSION = '0.1.0';

    private static ?string $file = null;

    public static function boot(string $file): void
    {
        self::$file = $file;

        // Before Two Factor, Germanized and WooCommerce are loaded: the settings
        // they and Mollie would otherwise read one query at a time.
        Performance\Options::prime();

        register_activation_hook($file, [Setup\Defaults::class, 'apply']);
        register_deactivation_hook($file, [Content\References::class, 'forgetAddresses']);

        Setup\Defaults::register();
        Catalog\AddToCart::register();
        Catalog\Names::register();
        Catalog\SupplierCataloguePage::register();
        Search\Index::register();
        Security\LoginMessages::register();
        Security\LoginThrottle::register();
        Security\Headers::register();
        Security\Hardening::register();
        Security\TwoFactorRequired::register();
        Performance\Pages::register();
        Performance\Products::register();
        Performance\WithdrawalScript::register();
        Performance\MollieCampaign::register();
        Legal\PrivacyNotes::register();
        Launch\Page::register();
        Content\References::register();

        if (is_admin()) {
            Admin\ProductPreview::register();
        }
    }

    /**
     * Whether a mistake in a template or in stored data should stop the page.
     * It should while developing, so it is noticed; a live shop has to stay up.
     */
    public static function strict(): bool
    {
        return function_exists('wp_get_environment_type')
            && in_array(wp_get_environment_type(), ['local', 'development'], true);
    }

    /**
     * Absolute path of a file inside the plugin directory.
     */
    public static function path(string $relative = ''): string
    {
        return dirname((string) self::$file).($relative !== '' ? '/'.ltrim($relative, '/') : '');
    }
}
