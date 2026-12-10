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
        $this->assertTrue(RobotsFile::shutsOut("User-agent: *\nDisallow: /\n", '/', 'Googlebot'));
        // Written any way search engines still read it: small letters, Windows line ends, a
        // byte order mark, comments, a second crawler named in the same group.
        $this->assertTrue(RobotsFile::shutsOut("\xEF\xBB\xBF# Testsystem\r\nuser-agent: Googlebot\r\nUSER-AGENT: * # alle\r\ndisallow: / # alles\r\n"));
        $this->assertTrue(RobotsFile::shutsOut("\xEF\xBB\xBF# Testsystem\r\nuser-agent: Googlebot\r\nUSER-AGENT: * # alle\r\ndisallow: / # alles\r\n", '/', 'bingbot'));
    }

    public function test_rules_for_single_crawlers_or_single_folders_let_the_shop_be_found(): void
    {
        $this->assertFalse(RobotsFile::shutsOut(''));
        $this->assertFalse(RobotsFile::shutsOut("User-agent: *\nDisallow:\n"));
        $this->assertFalse(RobotsFile::shutsOut("User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n"));
        $this->assertFalse(RobotsFile::shutsOut("User-agent: BadBot\nDisallow: /\n\nUser-agent: *\nDisallow: /wp-admin/\n"));
        $this->assertFalse(RobotsFile::shutsOut("User-agent: BadBot\nDisallow: /\n\nUser-agent: *\nDisallow: /wp-admin/\n", '/', 'Googlebot'));
        // A user-agent line after rules heads a group of its own.
        $this->assertFalse(RobotsFile::shutsOut("User-agent: *\nDisallow: /wp-admin/\nUser-agent: BadBot\nDisallow: /\n"));
        // Rules before any user-agent line belong to no group.
        $this->assertFalse(RobotsFile::shutsOut("Disallow: /\nUser-agent: *\nDisallow: /privat/\n"));
    }

    public function test_a_crawler_named_by_a_group_follows_that_group_and_not_the_one_for_everyone(): void
    {
        $named = "User-agent: Googlebot\nUser-agent: bingbot\nDisallow: /\n\nUser-agent: *\nDisallow:\n";
        $this->assertTrue(RobotsFile::shutsOut($named, '/', 'Googlebot'));
        $this->assertTrue(RobotsFile::shutsOut($named, '/', 'bingbot'));
        $this->assertFalse(RobotsFile::shutsOut($named));

        // Only Google and Bing let in: others stay out.
        $only = "User-agent: *\nDisallow: /\n\nUser-agent: Googlebot\nAllow: /\n\nUser-agent: Bingbot\nDisallow:\n";
        $this->assertFalse(RobotsFile::shutsOut($only, '/', 'Googlebot'));
        $this->assertFalse(RobotsFile::shutsOut($only, '/', 'bingbot'));
        $this->assertTrue(RobotsFile::shutsOut($only));

        // A name is matched without regard to case and up to its version; a longer name is another crawler.
        $this->assertTrue(RobotsFile::shutsOut("User-agent: GOOGLEBOT/2.1\nDisallow: /\n", '/', 'Googlebot'));
        $this->assertFalse(RobotsFile::shutsOut("User-agent: Googlebot-Image\nDisallow: /\n", '/', 'Googlebot'));

        // Several groups for the same crawler count as one.
        $split = "User-agent: Googlebot\nDisallow: /privat/\n\nUser-agent: *\nDisallow: /\n\nUser-agent: Googlebot\nDisallow: /entwurf/\n";
        $this->assertTrue(RobotsFile::allows($split, '/', 'Googlebot'));
        $this->assertFalse(RobotsFile::allows($split, '/privat/a', 'Googlebot'));
        $this->assertFalse(RobotsFile::allows($split, '/entwurf/b', 'Googlebot'));
        $this->assertFalse(RobotsFile::allows($split, '/', 'bingbot'));
    }

    public function test_a_shop_in_a_folder_of_its_domain_is_judged_by_its_folder(): void
    {
        $this->assertTrue(RobotsFile::shutsOut("User-agent: *\nDisallow: /laden/\n", '/laden/', 'Googlebot'));
        $this->assertFalse(RobotsFile::shutsOut("User-agent: *\nDisallow: /laden/\n", '/', 'Googlebot'));
        $this->assertFalse(RobotsFile::shutsOut("User-agent: *\nDisallow: /\nAllow: /laden/\n", '/laden/', 'Googlebot'));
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

    public function test_sitemaps_are_named_on_lines_of_their_own(): void
    {
        $this->assertSame(['https://stiqon.example/wp-sitemap.xml'], RobotsFile::sitemaps("User-agent: *\nDisallow:\n\nSitemap: https://stiqon.example/wp-sitemap.xml\n"));
        $this->assertSame(['https://stiqon.example/sitemap_index.xml', 'https://stiqon.example/news.xml'], RobotsFile::sitemaps("SITEMAP: https://stiqon.example/sitemap_index.xml\nsitemap:https://stiqon.example/news.xml"));
        $this->assertSame([], RobotsFile::sitemaps("User-agent: *\nDisallow:\n# Sitemap: https://stiqon.example/wp-sitemap.xml\n"));
        $this->assertSame([], RobotsFile::sitemaps("Sitemap:\n"));
    }
}
