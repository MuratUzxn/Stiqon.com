<?php

namespace Stiqon\Shop\Tests\Content;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Content\Addresses;

/**
 * When the plugin has WordPress rebuild the rules for the addresses of its
 * post types: once for new addresses, once for rules that lost them – never on
 * every request.
 */
final class AddressesTest extends TestCase
{
    public function test_a_new_installation_or_an_update_rebuilds_the_rules(): void
    {
        $this->assertSame([true, 'design-1'], Addresses::next(false, 'design-1', true));
        $this->assertSame([true, 'design-1'], Addresses::next(false, 'design-1', false));
        $this->assertSame([true, 'design-2'], Addresses::next('design-1', 'design-2', true));
        $this->assertSame([true, 'design-2'], Addresses::next('design-1:unkept', 'design-2', false));
    }

    public function test_addresses_that_are_known_cost_no_rebuild_and_no_write(): void
    {
        $this->assertSame([false, null], Addresses::next('design-1', 'design-1', true));
    }

    public function test_rules_rebuilt_without_the_list_are_rebuilt_once_more(): void
    {
        // The plugin was off without its hook, its marker stayed, and WordPress rebuilt its rules meanwhile.
        $this->assertSame([true, null], Addresses::next('design-1', 'design-1', false));
        // That brought the list back: the marker stays as it is.
        $this->assertNull(Addresses::afterRebuild('design-1', true));
    }

    public function test_the_rule_of_the_list_is_looked_for_where_wordpress_writes_it(): void
    {
        // Permalinks such as /%postname%/: the rules begin at the root of the site.
        $this->assertSame('design/?$', Addresses::rule('', 'design'));
        $this->assertSame('referenzen/?$', Addresses::rule('', 'referenzen'));
        // Permalinks that begin with index.php (/index.php/%postname%/), for servers without rewriting:
        // every rule begins with it. Looked for without it, the list would never be found there, and
        // after one rebuild the repair would never run again (Addresses::afterRebuild()).
        $this->assertSame('index.php/design/?$', Addresses::rule('index.php/', 'design'));
        $this->assertSame('index.php/referenzen/?$', Addresses::rule('index.php/', 'referenzen'));
    }

    public function test_rules_that_do_not_keep_the_list_are_not_rebuilt_on_every_request(): void
    {
        // A plugin that rewrites the rules, say: whatever is rebuilt, the list is not in them.
        $marker = false;
        $rebuilds = 0;

        for ($request = 0; $request < 100; $request++) {
            [$rebuild, $next] = Addresses::next($marker, 'design-1', false);
            $marker = $next ?? $marker;

            if ($rebuild) {
                $rebuilds++;
                $marker = Addresses::afterRebuild('design-1', false) ?? $marker;
            }
        }

        $this->assertSame(1, $rebuilds);
        $this->assertSame('design-1:unkept', $marker);

        // Once the list is in the rules again – a rebuild by somebody else –, a later loss is rebuilt for again.
        $this->assertSame([false, 'design-1'], Addresses::next($marker, 'design-1', true));
        $this->assertSame([true, null], Addresses::next('design-1', 'design-1', false));
    }
}
