<?php

namespace Stiqon\Shop\Tests\Cockpit;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Cockpit\Token;

/**
 * The report opens only for the token the shop was given, and only for one
 * that is long enough not to be guessed.
 */
final class TokenTest extends TestCase
{
    /** Names of their own: a constant, once defined, stays for the whole run. */
    private const FROM_ENVIRONMENT = 'STIQON_TEST_TOKEN_FROM_ENVIRONMENT';

    private const AS_CONSTANT = 'STIQON_TEST_TOKEN_AS_CONSTANT';

    protected function tearDown(): void
    {
        putenv(self::FROM_ENVIRONMENT);
        putenv(self::AS_CONSTANT);
    }

    public function test_without_a_token_the_report_stays_off(): void
    {
        $this->assertNull(Token::configured(self::FROM_ENVIRONMENT));

        putenv(self::FROM_ENVIRONMENT.'=   ');
        $this->assertNull(Token::configured(self::FROM_ENVIRONMENT));
    }

    public function test_a_short_token_is_not_taken(): void
    {
        putenv(self::FROM_ENVIRONMENT.'='.str_repeat('a', Token::MINIMUM - 1));
        $this->assertNull(Token::configured(self::FROM_ENVIRONMENT));

        putenv(self::FROM_ENVIRONMENT.'='.str_repeat('a', Token::MINIMUM));
        $this->assertSame(str_repeat('a', Token::MINIMUM), Token::configured(self::FROM_ENVIRONMENT));
    }

    public function test_the_token_comes_from_the_environment_without_the_spaces_around_it(): void
    {
        $token = bin2hex(random_bytes(32));
        putenv(self::FROM_ENVIRONMENT."= {$token}\n");

        $this->assertSame($token, Token::configured(self::FROM_ENVIRONMENT));
    }

    public function test_a_constant_comes_before_the_environment(): void
    {
        define(self::AS_CONSTANT, str_repeat('k', 40));
        putenv(self::AS_CONSTANT.'='.str_repeat('e', 40));

        $this->assertSame(str_repeat('k', 40), Token::configured(self::AS_CONSTANT));
    }

    public function test_only_a_bearer_header_presents_a_token(): void
    {
        $this->assertSame('abc123', Token::presented('Bearer abc123'));
        $this->assertSame('abc123', Token::presented('bearer abc123'));
        $this->assertSame('abc123', Token::presented('  Bearer  abc123 '));

        foreach (['', 'Bearer', 'Bearer ', 'abc123', 'Basic YWJjOmRlZg==', 'Bearer abc 123', 'Token abc123'] as $header) {
            $this->assertNull(Token::presented($header), $header);
        }
    }

    public function test_the_token_has_to_match_exactly(): void
    {
        $token = bin2hex(random_bytes(32));

        $this->assertTrue(Token::matches($token, $token));
        $this->assertFalse(Token::matches($token, null));
        $this->assertFalse(Token::matches($token, ''));
        $this->assertFalse(Token::matches($token, substr($token, 0, -1)));
        $this->assertFalse(Token::matches($token, $token.'0'));
        $this->assertFalse(Token::matches($token, strtoupper($token)));
    }
}
