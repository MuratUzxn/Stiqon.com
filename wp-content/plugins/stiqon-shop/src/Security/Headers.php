<?php

namespace Stiqon\Shop\Security;

/**
 * Headers every page of the shop, its login and its administration are sent
 * with. They tell the browser what not to allow; none of them changes how a
 * page looks or works.
 *
 * There is deliberately no policy for scripts (Content-Security-Policy with
 * script-src): WooCommerce, Germanized and the payment plugins write inline
 * scripts of their own, and such a policy would break checkout and payment.
 *
 * Files the web server hands out itself – pictures, stylesheets, scripts – do
 * not pass through WordPress; the server's own configuration can add the same
 * headers there (see the README).
 */
final class Headers
{
    /**
     * The headers for a page, by name.
     *
     * @return array<string, string>
     */
    public static function for(bool $secure): array
    {
        $headers = [
            // A file is what the server says it is: no browser turns an upload into a script.
            'X-Content-Type-Options' => 'nosniff',
            // Other sites learn which domain a visitor came from, not which page – no addresses of orders or accounts.
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // Only the shop may show its own pages in a frame, so nobody can lay their page over one of its buttons.
            // (The older header for older browsers, the newer one for the rest.)
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "frame-ancestors 'self'",
            // Nothing in the shop uses camera, microphone or location, so no script on its pages may ask for them.
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];

        if ($secure) {
            // A browser that reached the shop over HTTPS keeps to HTTPS for a year. Only this
            // domain: the owner's other subdomains may have reasons of their own.
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        return $headers;
    }

    public static function register(): void
    {
        add_action('send_headers', [self::class, 'send']);
        add_action('login_init', [self::class, 'send']);
        add_action('admin_init', [self::class, 'send']);
    }

    public static function send(): void
    {
        if (headers_sent()) {
            return;
        }

        foreach (self::for(is_ssl()) as $name => $value) {
            // A policy another plugin sends stays in force beside this one: browsers apply both.
            header($name.': '.$value, $name !== 'Content-Security-Policy');
        }
    }
}
