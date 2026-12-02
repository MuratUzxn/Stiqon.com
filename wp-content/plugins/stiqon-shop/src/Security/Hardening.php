<?php

namespace Stiqon\Shop\Security;

use WP_Error;
use WP_REST_Request;

/**
 * Doors of WordPress the shop does not use, closed – each is a way in that
 * attacks try first:
 *
 * - XML-RPC, the interface of old blog clients and pingbacks: logins without
 *   the brake or the second factor, and pingbacks that make the shop call
 *   other servers.
 * - The file editor of the administration, which writes PHP into theme and
 *   plugins: the shortest way from a stolen session to code on the server.
 *   (Administrators can still install plugins – the second factor is what
 *   guards their sessions.)
 * - Application passwords, logins for programs that skip the second factor.
 *   WooCommerce's own REST keys are separate and keep working.
 * - Everything that shows the names of the accounts behind the shop, half of
 *   what a login needs: author pages (also /?author=1, which WordPress
 *   forwards to the author's name), the user list of the REST interface,
 *   WordPress' sitemap of users, the author in embeds (oEmbed) – and the feeds,
 *   which name the author of every entry. The shop has no blog to feed.
 * - Trackbacks, the other half of pingbacks: the shop takes none – on a live
 *   site WordPress would, for any post whose pings are open, as its first post
 *   and page have them –, and WordPress' trackback address forwards anybody
 *   who asks without sending one to the address of whatever post they name by
 *   its number.
 */
final class Hardening
{
    /** What the file editor of the administration needs. */
    private const FILE_EDITING = ['edit_files', 'edit_plugins', 'edit_themes'];

    /** Whether this request asked for an author page, a feed or a trackback, and gets a missing page instead. */
    private static bool $closed = false;

    public static function register(): void
    {
        add_filter('xmlrpc_enabled', '__return_false');
        add_filter('xmlrpc_methods', '__return_empty_array');
        add_filter('pings_open', '__return_false');
        add_filter('wp_headers', [self::class, 'withoutPingback']);
        add_filter('map_meta_cap', [self::class, 'withoutFileEditing'], 10, 2);
        add_filter('wp_is_application_passwords_available', '__return_false');
        add_filter('request', [self::class, 'withoutAuthorsAndFeeds']);
        add_filter('redirect_canonical', [self::class, 'stayMissing']);
        add_filter('wp_redirect', [self::class, 'stayMissing']);
        add_filter('rest_pre_dispatch', [self::class, 'guardUsers'], 10, 3);
        add_filter('wp_sitemaps_add_provider', [self::class, 'withoutUserSitemap'], 10, 2);
        add_filter('oembed_response_data', [self::class, 'withoutAuthor']);
    }

    public static function withoutPingback(mixed $headers): mixed
    {
        if (is_array($headers)) {
            unset($headers['X-Pingback']);
        }

        return $headers;
    }

    /**
     * @param mixed $caps What WordPress asks of the account for $cap.
     */
    public static function withoutFileEditing(mixed $caps, mixed $cap = ''): mixed
    {
        if (is_array($caps) && in_array($cap, self::FILE_EDITING, true)) {
            $caps[] = 'do_not_allow';
        }

        return $caps;
    }

    /**
     * An author page, by name or by number, a feed or a trackback is a page that
     * is not there. A trackback is what WordPress takes for one: any "tb" but an
     * empty one – ?tb=1, or /<post>/trackback/. The administration and the REST
     * interface read the same query variables for their own purposes and are
     * left alone – the REST interface only where it answers: WordPress serves it
     * for a rest_route that is not empty (rest_api_loaded()). An empty one, as in
     * /?author=1&rest_route=, is an ordinary page request and must not open the
     * author page again.
     */
    public static function withoutAuthorsAndFeeds(mixed $vars): mixed
    {
        if (! is_array($vars) || is_admin() || (defined('WP_ADMIN') && WP_ADMIN) || ! empty($vars['rest_route'])) {
            return $vars;
        }

        if (! isset($vars['author']) && ! isset($vars['author_name']) && ! isset($vars['feed']) && ($vars['tb'] ?? '') === '') {
            return $vars;
        }

        unset($vars['author'], $vars['author_name'], $vars['feed'], $vars['tb']);
        $vars['error'] = '404';
        self::$closed = true;

        return $vars;
    }

    /**
     * WordPress answers a missing page by guessing what was meant and forwarding
     * there – from a product's feed to the product. An author page, a feed or a
     * trackback is simply not there, and forwards nowhere: neither by that guess
     * (redirect_canonical) nor by any other redirect (wp_redirect). The latter is
     * for wp-trackback.php, which WordPress also answers at its own address: it
     * reads the request as above, a missing page, and then forwards to the
     * address of the post named by the number at the end of the address
     * (/wp-trackback.php?x=/<number>) all the same.
     */
    public static function stayMissing(mixed $redirect): mixed
    {
        return self::$closed ? false : $redirect;
    }

    /**
     * The users of the REST interface (/wp/v2/users and below) are for the
     * shop's staff, who need them in the editor. Routes are matched without
     * regard to case, so they are compared that way too.
     */
    public static function guardUsers(mixed $result, mixed $server = null, mixed $request = null): mixed
    {
        if ($result !== null || ! $request instanceof WP_REST_Request) {
            return $result;
        }

        if (! str_starts_with(strtolower($request->get_route()), '/wp/v2/users') || current_user_can('edit_posts')) {
            return $result;
        }

        return new WP_Error(
            'rest_user_cannot_view',
            'Die Konten des Shops sind nur für seine Mitarbeiter einsehbar.',
            ['status' => rest_authorization_required_code()],
        );
    }

    public static function withoutUserSitemap(mixed $provider, mixed $name = ''): mixed
    {
        return $name === 'users' ? false : $provider;
    }

    public static function withoutAuthor(mixed $data): mixed
    {
        if (is_array($data)) {
            unset($data['author_name'], $data['author_url']);
        }

        return $data;
    }
}
