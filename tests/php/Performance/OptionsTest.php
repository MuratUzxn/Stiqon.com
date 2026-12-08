<?php

namespace Stiqon\Shop\Tests\Performance;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Performance\Options;

/**
 * Which settings are read ahead, and when not. That WordPress then answers
 * every read as before, with one query, needs WordPress
 * (tests/integration/performance.php).
 */
final class OptionsTest extends TestCase
{
    protected function setUp(): void
    {
        unset($GLOBALS['stiqon_test_admin'], $GLOBALS['stiqon_test_installing'], $GLOBALS['stiqon_test_multisite'], $GLOBALS['stiqon_test_object_cache'], $GLOBALS['stiqon_test_primed']);
    }

    protected function tearDown(): void
    {
        $this->setUp();
    }

    public function test_every_name_is_one_the_database_can_hold_and_is_asked_for_once(): void
    {
        $names = Options::names(true, true);

        $this->assertSame(array_values(array_unique($names)), $names);

        foreach ($names as $name) {
            // The column for the names holds 191 characters.
            $this->assertMatchesRegularExpression('/^[a-z0-9_\-]{1,191}$/i', $name);
        }
    }

    public function test_the_legal_checkboxes_of_germanized_are_not_read_ahead(): void
    {
        // Germanized takes them out of the cache right before it reads them: asked for ahead, they would be read twice.
        $this->assertNotContains('woocommerce_gzd_legal_checkboxes_settings', Options::names(true, true));
    }

    public function test_a_transient_is_asked_for_with_its_expiry(): void
    {
        $names = Options::names(true, true);

        foreach ([...Options::TRANSIENTS, ...Options::ADMIN_TRANSIENTS] as $transient) {
            $this->assertContains("_transient_{$transient}", $names);
            $this->assertContains("_transient_timeout_{$transient}", $names);
        }

        foreach ([...Options::SITE_TRANSIENTS, ...Options::ADMIN_SITE_TRANSIENTS] as $transient) {
            $this->assertContains("_site_transient_{$transient}", $names);
            $this->assertContains("_site_transient_timeout_{$transient}", $names);
        }
    }

    public function test_those_of_the_administration_are_asked_for_there_alone(): void
    {
        $own = Options::ADMIN_NAMES;

        foreach (Options::ADMIN_TRANSIENTS as $transient) {
            array_push($own, "_transient_{$transient}", "_transient_timeout_{$transient}");
        }

        foreach (Options::ADMIN_SITE_TRANSIENTS as $transient) {
            array_push($own, "_site_transient_{$transient}", "_site_transient_timeout_{$transient}");
        }

        $this->assertSame([], array_values(array_intersect($own, Options::names())));
        $this->assertEqualsCanonicalizing([...Options::names(), ...$own], Options::names(true, true));
    }

    public function test_all_of_them_are_asked_for_at_once(): void
    {
        Options::prime();

        $this->assertSame([Options::names()], $GLOBALS['stiqon_test_primed']);
    }

    public function test_in_the_administration_its_own_come_along(): void
    {
        $GLOBALS['stiqon_test_admin'] = true;

        Options::prime();

        $this->assertSame([Options::names(true, true)], $GLOBALS['stiqon_test_primed']);
    }

    public function test_where_an_object_cache_keeps_transients_only_the_settings_are_asked_for(): void
    {
        $GLOBALS['stiqon_test_object_cache'] = true;

        Options::prime();
        $GLOBALS['stiqon_test_admin'] = true;
        Options::prime();

        $this->assertSame([Options::NAMES, [...Options::NAMES, ...Options::ADMIN_NAMES]], $GLOBALS['stiqon_test_primed']);
    }

    public function test_nothing_is_read_ahead_while_wordpress_installs_or_on_a_network_of_sites(): void
    {
        $GLOBALS['stiqon_test_installing'] = true;
        Options::prime();

        $GLOBALS['stiqon_test_installing'] = false;
        $GLOBALS['stiqon_test_multisite'] = true;
        Options::prime();

        $this->assertArrayNotHasKey('stiqon_test_primed', $GLOBALS);
    }
}
