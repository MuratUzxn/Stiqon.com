<?php

namespace Stiqon\Shop\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Security\LoginKeys;

/**
 * What the login brake counts by: spellings of one name are one name, the
 * addresses of one connection are one connection.
 */
final class LoginKeysTest extends TestCase
{
    #[DataProvider('spellings')]
    public function test_spellings_the_database_takes_for_one_account_are_one_name(string $spelling): void
    {
        $this->assertSame('admin', LoginKeys::name($spelling));
    }

    public static function spellings(): array
    {
        return [
            'as it is' => ['admin'],
            'capitals' => ['ADMIN'],
            'surrounding spaces' => ['  admin '],
            'zero-width space' => ["ad\u{200B}min"],
            'zero-width joiner and byte order mark' => ["\u{FEFF}ad\u{200D}min"],
            'soft hyphen' => ["ad\u{00AD}min"],
            'full-width letters' => ['ａｄｍｉｎ'],
            'accent' => ['ádmin'],
            'combining accent' => ["a\u{0301}dmin"],
            'control character' => ["ad\u{0007}min"],
        ];
    }

    public function test_different_names_stay_different(): void
    {
        $this->assertNotSame(LoginKeys::name('admin'), LoginKeys::name('admin2'));
        $this->assertNotSame(LoginKeys::name('erika'), LoginKeys::name('erika@example.com'));
        $this->assertSame('erika mustermann', LoginKeys::name("Erika \t Mustermann"));
        $this->assertSame('', LoginKeys::name("\u{200B}"));
    }

    public function test_ipv4_counts_by_the_address(): void
    {
        $this->assertSame('192.0.2.7', LoginKeys::network('192.0.2.7'));
        $this->assertNotSame(LoginKeys::network('192.0.2.7'), LoginKeys::network('192.0.2.8'));
    }

    public function test_an_ipv4_address_written_as_ipv6_is_the_ipv4_address(): void
    {
        $this->assertSame('192.0.2.7', LoginKeys::network('::ffff:192.0.2.7'));
        $this->assertSame('192.0.2.7', LoginKeys::network('::FFFF:c000:0207'));
    }

    public function test_ipv6_counts_by_the_network_a_connection_gets(): void
    {
        $this->assertSame('2001:db8:1:2::/64', LoginKeys::network('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        $this->assertSame(LoginKeys::network('2001:db8:1:2::1'), LoginKeys::network('2001:0db8:0001:0002:ffff:ffff:ffff:ffff'));
        $this->assertNotSame(LoginKeys::network('2001:db8:1:2::1'), LoginKeys::network('2001:db8:1:3::1'));
    }

    public function test_what_is_no_address_has_no_connection(): void
    {
        $this->assertNull(LoginKeys::network(''));
        $this->assertNull(LoginKeys::network('unknown'));
        $this->assertNull(LoginKeys::network('192.0.2.300'));
    }
}
