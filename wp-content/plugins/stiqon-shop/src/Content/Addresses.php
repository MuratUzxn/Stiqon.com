<?php

namespace Stiqon\Shop\Content;

/**
 * The addresses of the plugin's post types (/design/, /referenzen/ and the
 * pages below them). WordPress keeps the rules for all its addresses in one
 * stored list and rebuilds that list at times: when the permalink settings are
 * opened, the theme is switched, WooCommerce saves its settings or updates
 * itself. A rebuild while the plugin is off leaves its addresses out.
 *
 * The plugin can go off without its deactivation hook running: when its folder
 * is renamed – as docs/INSTALL.de.md advises after a failed update – WordPress
 * simply does not load it. So a marker alone, cleared by that hook, does not
 * tell whether WordPress still knows the addresses; the stored list does.
 */
final class Addresses
{
    /** Added to a type's marker when even a rebuild left its list out of the rules. */
    private const UNKEPT = ':unkept';

    /**
     * Has WordPress rebuild its rules once when a type's addresses changed (its
     * marker is not $version: a new installation, an update) or when the stored
     * rules lack the address of the type's list.
     *
     * @param  string  $option  where the type's marker is kept
     * @param  string  $version  the marker of the addresses the type has now
     * @param  string  $archive  the address of its list, registered without the permalinks' front ("design")
     */
    public static function learn(string $option, string $version, string $archive): void
    {
        [$rebuild, $marker] = self::next(get_option($option), $version, self::known($archive));

        if ($marker !== null) {
            update_option($option, $marker);
        }

        if (! $rebuild) {
            return;
        }

        // WordPress rebuilds them at wp_loaded (priority 10), once every type has registered its addresses.
        flush_rewrite_rules(false);

        add_action('wp_loaded', static function () use ($option, $version, $archive): void {
            $marker = self::afterRebuild($version, self::known($archive));

            if ($marker !== null) {
                update_option($option, $marker);
            }
        }, 11);
    }

    /**
     * What to do on a request: whether to rebuild the rules, and the marker to
     * keep (null: leave it as it is). Where the list is known, nothing.
     *
     * @param  mixed  $learnt  the marker kept so far (false: none)
     * @param  bool  $known  whether the stored rules know the address of the type's list
     * @return array{0: bool, 1: ?string}
     */
    public static function next(mixed $learnt, string $version, bool $known): array
    {
        return match (true) {
            $learnt === $version => [! $known, null],
            // Seen in the rules again: a later loss is rebuilt for again.
            $learnt === $version.self::UNKEPT => [false, $known ? $version : null],
            default => [true, $version],
        };
    }

    /**
     * The marker to keep after a rebuild (null: leave it as it is). Never a
     * rebuild on every request: rules that lack the list even after one – a
     * plugin that rewrites them, say – are not rebuilt for it again until it is
     * seen in them once more.
     */
    public static function afterRebuild(string $version, bool $known): ?string
    {
        return $known ? null : $version.self::UNKEPT;
    }

    /**
     * The key of the rule for the address of a type's list, as WordPress
     * writes it for a list that does not follow the permalinks' front:
     * "design/?$", or "index.php/design/?$" where the permalinks begin with
     * index.php – then WordPress' root is "index.php/".
     *
     * @param  string  $root  where WordPress' rules begin (WP_Rewrite::$root): "" or "index.php/"
     * @param  string  $archive  the address of the list ("design")
     */
    public static function rule(string $root, string $archive): string
    {
        return $root.$archive.'/?$';
    }

    /**
     * Whether the stored rules know the address of the list – or there is
     * nothing to look at: without pretty permalinks WordPress uses no rules, and
     * an empty list it fills by itself, with every type that is registered.
     */
    private static function known(string $archive): bool
    {
        global $wp_rewrite;

        $rules = get_option('rewrite_rules');

        if (! $wp_rewrite->using_permalinks() || ! is_array($rules) || $rules === []) {
            return true;
        }

        return isset($rules[self::rule($wp_rewrite->root, $archive)]);
    }
}
