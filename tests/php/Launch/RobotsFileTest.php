<?php

namespace Stiqon\Shop\Tests\Launch;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Launch\RobotsFile;

/**
 * How the check before opening reads a robots.txt file someone left in the web
 * directory – as search engines read it.
 */
final class RobotsFileTest extends TestCase
{
    public function test_the_file_of_a_staging_site_shuts_everyone_out(): void
    {
        $this->assertTrue(RobotsFile::shutsOut("User-agent: *\nDisallow: /\n"));
        $this->assertTrue(RobotsFile::shutsOut("User-agent: *\nDisallow: /*"));
        // Written any way search engines still read it: small letters, Windows line ends, a
        // byte order mark, comments, a second crawler named in the same group.
        $this->assertTrue(RobotsFile::shutsOut("\xEF\xBB\xBF# Testsystem\r\nuser-agent: Googlebot\r\nUSER-AGENT: * # alle\r\ndisallow: / # alles\r\n"));
    }

    public function test_rules_for_single_crawlers_or_single_folders_let_the_shop_be_found(): void
    {
        $this->assertFalse(RobotsFile::shutsOut(''));
        $this->assertFalse(RobotsFile::shutsOut("User-agent: *\nDisallow:\n"));
        $this->assertFalse(RobotsFile::shutsOut("User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n"));
        $this->assertFalse(RobotsFile::shutsOut("User-agent: BadBot\nDisallow: /\n\nUser-agent: *\nDisallow: /wp-admin/\n"));
        // A user-agent line after rules heads a group of its own.
        $this->assertFalse(RobotsFile::shutsOut("User-agent: *\nDisallow: /wp-admin/\nUser-agent: BadBot\nDisallow: /\n"));
        // Rules before any user-agent line belong to no group.
        $this->assertFalse(RobotsFile::shutsOut("Disallow: /\nUser-agent: *\nDisallow: /privat/\n"));
    }

    public function test_the_longest_rule_decides_and_an_allow_wins_a_tie(): void
    {
        $this->assertFalse(RobotsFile::shutsOut("User-agent: *\nDisallow: /\nAllow: /\n"));
        $this->assertTrue(RobotsFile::allows("User-agent: *\nDisallow: /\nAllow: /$\n", '/'));
        $this->assertFalse(RobotsFile::allows("User-agent: *\nDisallow: /\nAllow: /$\n", '/sticker/'));
        $this->assertTrue(RobotsFile::allows("User-agent: *\nDisallow: /privat/\nAllow: /privat/offen/\n", '/privat/offen/seite/'));
        $this->assertFalse(RobotsFile::allows("User-agent: *\nDisallow: /privat/\nAllow: /privat/offen/\n", '/privat/anderes/'));
        $this->assertFalse(RobotsFile::allows("User-agent: *\nDisallow: /*?add-to-cart=\n", '/produkt/?add-to-cart=5'));
        $this->assertTrue(RobotsFile::allows("User-agent: *\nDisallow: /*.pdf$\n", '/katalog.pdf?seite=2'));
    }

    public function test_a_sitemap_is_named_on_a_line_of_its_own(): void
    {
        $this->assertTrue(RobotsFile::namesSitemap("User-agent: *\nDisallow:\n\nSitemap: https://stiqon.example/wp-sitemap.xml\n"));
        $this->assertTrue(RobotsFile::namesSitemap('SITEMAP: https://stiqon.example/sitemap_index.xml'));
        $this->assertFalse(RobotsFile::namesSitemap("User-agent: *\nDisallow:\n# Sitemap: https://stiqon.example/wp-sitemap.xml\n"));
        $this->assertFalse(RobotsFile::namesSitemap("Sitemap:\n"));
    }
}
