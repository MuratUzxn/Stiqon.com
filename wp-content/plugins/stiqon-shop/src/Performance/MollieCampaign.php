<?php

namespace Stiqon\Shop\Performance;

use Closure;
use DateTimeImmutable;
use ReflectionFunction;
use WP_Hook;

/**
 * Mollie 8.2 looks at every text WordPress translates, for a sign-up campaign
 * that ended on 10 December 2025 (src/Settings/SettingsModule.php: "Todo
 * REMOVE after 10th Dec 2025"). Since then it hands each text back as it came,
 * after working out two dates. A page translates some 2,000 texts, the cart
 * 7,000, a call to WooCommerce's Store API 11,000: without the filter the cart
 * answered 10 ms sooner, the Store API 14 ms; other pages by too little to
 * tell apart from the noise.
 *
 * Once Mollie has added it, that filter is taken out again – only that one,
 * recognised by its code: should an update of Mollie change it, it stays, and
 * the check says so.
 */
final class MollieCampaign
{
    private const FILE = 'mollie-payments-for-woocommerce/src/Settings/SettingsModule.php';

    /** The closure as Mollie 8.2 adds it, its white space left out (md5). */
    private const CODE = '667de17cc4c91fc0509c2d924a8fa73a';

    private const ENDED = '2025-12-10';

    public static function register(): void
    {
        // Mollie sets itself up on plugins_loaded, at 10.
        add_action('plugins_loaded', [self::class, 'remove'], 11);
    }

    public static function remove(): void
    {
        $hook = $GLOBALS['wp_filter']['gettext'] ?? null;

        if (! $hook instanceof WP_Hook || new DateTimeImmutable(self::ENDED) >= new DateTimeImmutable()) {
            return;
        }

        foreach ($hook->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $callback) {
                if ($callback['function'] instanceof Closure && self::campaign($callback['function'])) {
                    remove_filter('gettext', $callback['function'], $priority);
                }
            }
        }
    }

    /** Whether a closure is Mollie's campaign, as Mollie 8.2 wrote it. */
    public static function campaign(Closure $closure): bool
    {
        $function = new ReflectionFunction($closure);
        $file = wp_normalize_path((string) $function->getFileName());

        if (! str_ends_with($file, '/'.self::FILE) || ! is_readable($file)) {
            return false;
        }

        $lines = (array) file($file);
        $code = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

        return md5((string) preg_replace('/\s+/', '', $code)) === self::CODE;
    }
}
