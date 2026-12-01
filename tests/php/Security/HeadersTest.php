<?php

namespace Stiqon\Shop\Tests\Security;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Security\Headers;

/**
 * What every page tells the browser not to allow.
 */
final class HeadersTest extends TestCase
{
    public function test_every_page_says_what_the_browser_must_not_allow(): void
    {
        $this->assertSame([
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Content-Security-Policy' => "frame-ancestors 'self'",
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ], Headers::for(false));
    }

    public function test_only_over_https_the_browser_is_told_to_keep_to_https(): void
    {
        $this->assertArrayNotHasKey('Strict-Transport-Security', Headers::for(false));
        // For this domain only, without "includeSubDomains" or "preload": the owner's other
        // subdomains are not the shop's to decide.
        $this->assertSame('max-age=31536000', Headers::for(true)['Strict-Transport-Security']);
    }

    public function test_no_policy_for_scripts_that_would_break_checkout_and_payment(): void
    {
        foreach ([false, true] as $secure) {
            $this->assertSame("frame-ancestors 'self'", Headers::for($secure)['Content-Security-Policy']);
        }
    }
}
