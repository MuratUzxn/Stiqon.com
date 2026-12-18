<?php

namespace Stiqon\Shop\Tests\Content;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Content\Designs;

/**
 * Which designs the shop shows, and which filter values of the list it accepts.
 */
final class DesignsTest extends TestCase
{
    public function test_a_published_design_with_its_image_and_that_image_released_is_shown(): void
    {
        $this->assertTrue(Designs::shown('publish', 42, '42'));
        $this->assertNull(Designs::reason('publish', 42, '42'));
        $this->assertTrue(Designs::shown('publish', 42, 42));
    }

    public function test_each_condition_alone_keeps_a_design_back(): void
    {
        $this->assertFalse(Designs::shown('draft', 42, '42'));
        $this->assertFalse(Designs::shown('publish', 0, '42'));
        $this->assertFalse(Designs::shown('publish', 42, ''));
    }

    public function test_only_a_published_design_counts(): void
    {
        foreach (['draft', 'pending', 'private', 'future', 'trash', 'auto-draft', ''] as $status) {
            $this->assertFalse(Designs::shown($status, 42, '42'), $status);
        }
    }

    public function test_a_release_holds_for_the_image_that_was_checked_only(): void
    {
        // A new picture – exchanged, or the first one of a design released without – was not checked.
        foreach (['41', '1', '0', '042', '42 ', ' 42', 'yes', null, false, true, [], ['42'], 42.0] as $value) {
            $this->assertFalse(Designs::shown('publish', 42, $value), var_export($value, true));
        }

        $this->assertFalse(Designs::shown('publish', 0, '0'), 'released without a picture');
    }

    public function test_the_administration_is_told_the_first_reason(): void
    {
        $this->assertSame('nicht veröffentlicht', Designs::reason('draft', 0, ''));
        $this->assertSame('das Vorschaubild fehlt', Designs::reason('publish', 0, '0'));
        $this->assertSame('nicht freigegeben', Designs::reason('publish', 42, ''));
        $this->assertSame('neues Vorschaubild, nicht freigegeben', Designs::reason('publish', 43, '42'));
    }

    public function test_a_filter_is_one_the_list_offers_or_none(): void
    {
        $offered = ['sticker', 'flyer'];

        $this->assertSame('flyer', Designs::pick('flyer', $offered));
        $this->assertNull(Designs::pick('plakat', $offered));
        $this->assertNull(Designs::pick('Flyer', $offered));
        $this->assertNull(Designs::pick('', $offered));
        $this->assertNull(Designs::pick(null, $offered));
        $this->assertNull(Designs::pick(['flyer'], $offered));
        $this->assertNull(Designs::pick('flyer', []));
    }

    public function test_media_count_where_they_are_areas_in_the_areas_order(): void
    {
        $areas = ['sticker' => 'Sticker', 'flyer' => 'Flyer', 'plakate' => 'Plakate', 'textilien' => 'Textilien'];
        $term = static fn (string $slug, string $name): array => ['slug' => $slug, 'name' => $name];

        // As WordPress lists them: in the order they were made, "Plakate" last; and one that is no area.
        $carried = [$term('textilien', 'Textilien'), $term('messe', 'Messe'), $term('sticker', 'Sticker'), $term('plakate', 'Plakate')];

        $this->assertSame([$term('sticker', 'Sticker'), $term('plakate', 'Plakate'), $term('textilien', 'Textilien')], Designs::inAreaOrder($carried, $areas));
        $this->assertSame([], Designs::inAreaOrder([$term('messe', 'Messe')], $areas));
        $this->assertSame([], Designs::inAreaOrder([], $areas));
        // A medium renamed in the administration keeps its name; the slug ties it to its area.
        $this->assertSame([$term('flyer', 'Handzettel')], Designs::inAreaOrder([$term('flyer', 'Handzettel')], $areas));
    }

    public function test_without_areas_every_medium_counts_in_the_order_given(): void
    {
        $terms = [['slug' => 'messe', 'name' => 'Messe'], ['slug' => 'sticker', 'name' => 'Sticker']];

        $this->assertSame($terms, Designs::inAreaOrder($terms, []));
    }

    public function test_a_filter_offers_only_what_leads_to_a_design_within_the_other(): void
    {
        $term = static fn (string $slug, string $name): array => ['slug' => $slug, 'name' => $name];
        $occasions = [$term('eroeffnung', 'Eröffnung'), $term('feier', 'Feier'), $term('rabattaktion', 'Rabattaktion')];
        $media = [$term('sticker', 'Sticker'), $term('flyer', 'Flyer'), $term('plakate', 'Plakate')];
        // The shown designs: a sticker and a flyer for each occasion, a poster for a party – and one for posters and stickers alike.
        $designs = [
            ['stiqon_design_medium' => ['sticker'], 'stiqon_design_occasion' => ['eroeffnung']],
            ['stiqon_design_medium' => ['flyer'], 'stiqon_design_occasion' => ['rabattaktion']],
            ['stiqon_design_medium' => ['plakate'], 'stiqon_design_occasion' => ['feier']],
            ['stiqon_design_medium' => ['plakate', 'sticker'], 'stiqon_design_occasion' => ['feier']],
            // Without an occasion: it counts for none.
            ['stiqon_design_medium' => ['flyer']],
        ];
        $within = static fn (array $terms, string $taxonomy, string $other, ?string $chosen, ?string $current = null): array => Designs::within($terms, $designs, $taxonomy, $other, $chosen, $current);

        // Nothing chosen in the other filter: everything.
        $this->assertSame($occasions, $within($occasions, 'stiqon_design_occasion', 'stiqon_design_medium', null));
        // Posters: only the party.
        $this->assertSame([$term('feier', 'Feier')], $within($occasions, 'stiqon_design_occasion', 'stiqon_design_medium', 'plakate'));
        // Stickers, through the design for both, also the party.
        $this->assertSame([$term('eroeffnung', 'Eröffnung'), $term('feier', 'Feier')], $within($occasions, 'stiqon_design_occasion', 'stiqon_design_medium', 'sticker'));
        $this->assertSame([$term('sticker', 'Sticker'), $term('plakate', 'Plakate')], $within($media, 'stiqon_design_medium', 'stiqon_design_occasion', 'feier'));
        // The current entry stays, even where the two lead to nothing together.
        $this->assertSame([$term('eroeffnung', 'Eröffnung'), $term('feier', 'Feier')], $within($occasions, 'stiqon_design_occasion', 'stiqon_design_medium', 'plakate', 'eroeffnung'));
        // A term no shown design carries is never offered by way of the other.
        $this->assertSame([], $within($occasions, 'stiqon_design_occasion', 'stiqon_design_medium', 'textilien'));
    }

    public function test_a_list_that_names_posts_loses_the_kept_ones_there(): void
    {
        // WordPress ignores "post__not_in" as soon as "post__in" names posts – the interface's ?include=….
        $this->assertSame(['post__in' => [3]], Designs::without(['post__in' => [2, 3]], [2, 5]));
        $this->assertSame(['post__in' => [3]], Designs::without(['post__in' => ['2', '3']], [2]));
        // Nothing left: the post that does not exist, never an empty list, which would be no limit at all.
        $this->assertSame(['post__in' => [0]], Designs::without(['post__in' => [2]], [2, 5]));
        // A list that names none leaves them out.
        $this->assertSame(['post__not_in' => [7, 2, 5]], Designs::without(['post__not_in' => [7]], [2, 5]));
        $this->assertSame(['post__in' => [], 'post__not_in' => [2]], Designs::without(['post__in' => []], [2]));
        // Nothing to leave out: the list as it was asked for.
        $this->assertSame(['post__in' => [2]], Designs::without(['post__in' => [2]], []));
    }

    public function test_a_path_is_tidied_up_as_wordpress_tidies_it_before_it_forwards(): void
    {
        $tidied = static fn (string $path, bool $throughIndex = false): string => Designs::tidiedPath($path, 'index.php', $throughIndex, 'page', 'comment-page');

        // Punctuation, a non-breaking space and /index.php at the end, repeated slashes, the octets in lower case.
        foreach (['/!', '/%2C', '/%c2%a0', '/%C2%A0', '/index.php!', '/!/!/!', '/'] as $end) {
            $this->assertSame('/design/beispiel-herbstmarkt', $tidied('/design/beispiel-herbstmarkt'.$end), $end);
        }

        $this->assertSame('/design/beispiel-herbstmarkt', $tidied('/design//beispiel-herbstmarkt/'));
        $this->assertSame('', $tidied('/%E2%80%9C'));
        // /index.php/ only where the permalinks do not go through it.
        $this->assertSame('/design/beispiel-herbstmarkt', $tidied('/index.php/design/beispiel-herbstmarkt/!'));
        $this->assertSame('/index.php/design/beispiel-herbstmarkt', $tidied('/index.php/design/beispiel-herbstmarkt/!', true));

        // The endings of pages and feeds, one after the other, and a feed's name from inside the path once
        // one of them ends it – one per round, as WordPress takes one of two in a row.
        foreach (['/feed/', '/comments/feed/', '/rss/comment-page-2/', '/feed/index.php', '/page/2!/page/3!'] as $end) {
            $this->assertSame('/design/beispiel-herbstmarkt', $tidied('/design/beispiel-herbstmarkt'.$end), $end);
        }

        $this->assertSame('/design/beispiel-herbstmarkt', $tidied('/design/rss/beispiel-herbstmarkt/comment-page-2/'));
        $this->assertSame('/design/rss/beispiel-herbstmarkt', $tidied('/design/rss/beispiel-herbstmarkt/'));
        $this->assertSame('/design/beispiel-herbstmarkt/FEED', $tidied('/design/beispiel-herbstmarkt/FEED/'));
        $this->assertSame('/design/feed/beispiel-herbstmarkt', $tidied('/design/feed/feed/beispiel-herbstmarkt/page/2/'));
        $this->assertSame('/design/beispiel-herbstmarkt', $tidied('/design/feed/feed/beispiel-herbstmarkt/page/2/page/3/'));
        // WordPress strips the feed before it folds the slashes.
        $this->assertSame('/design/comments', $tidied('/design/comments//feed'));
        // /index.php/ inside the path goes from what is left once an end is cut off it, not from the whole.
        $this->assertSame('/x/comments', $tidied('/x/comments/index.php/rss'));
        $this->assertSame('/design/beispiel-herbstmarkt/comments', $tidied('/design/beispiel-herbstmarkt/comments/index.php/rss2/'));
        // The names of further pages are WordPress' own, translated or not.
        $this->assertSame('/sticker', Designs::tidiedPath('/sticker/seite/2/', 'index.php', false, 'seite', 'kommentar-seite'));
        $this->assertSame('/sticker', Designs::tidiedPath('/sticker/kommentar-seite-2/', 'index.php', false, 'seite', 'kommentar-seite'));
        $this->assertSame('/sticker/page/2', Designs::tidiedPath('/sticker/page/2/', 'index.php', false, 'seite', 'kommentar-seite'));
    }

    public function test_a_path_comes_out_as_if_every_tidy_up_went_over_the_whole_of_it_in_every_round(): void
    {
        $pieces = ['/page/2', '/page2', '/2', '/page', '/comment-page-3', '/feed', '/rss', '/rss2', '/rdf', '/atom', '/FEED', '/comments', '/comments/feed', '/commentsrss2',
            '/feedx', '/index.php', '/index.phpx', '/x', '/beispiel-herbstmarkt', '!', '.', ')', '%c2%a0', '%C2%A0', '%20', '%2C', '%e2%80%9c', '%E2%80%9D', '/', '//', '\\'];
        $settings = [['index.php', false, 'page', 'comment-page'], ['index.php', true, 'page', 'comment-page'], ['index.php', false, 'seite', 'kommentar-seite']];

        mt_srand(4024);

        try {
            for ($i = 0; $i < 1500; $i++) {
                $path = '';

                for ($count = mt_rand(0, 12); $count > 0; $count--) {
                    $path .= $pieces[mt_rand(0, count($pieces) - 1)];
                }

                foreach ($settings as [$index, $throughIndex, $paging, $commentsPaging]) {
                    $this->assertSame(self::roundByRound($path, $index, $throughIndex, $paging, $commentsPaging), Designs::tidiedPath($path, $index, $throughIndex, $paging, $commentsPaging), $path);
                }
            }
        } finally {
            mt_srand();
        }
    }

    public function test_a_path_of_thousands_of_layers_takes_time_in_proportion_to_its_length(): void
    {
        // Crafted addresses of 16 KB, as anyone may ask for: WordPress forwards each a layer shorter, and the
        // gate tidies up both. Round by round over the whole path, this took seconds. Two of them keep a tidy-up
        // of the middle busy – repeated slashes, a feed's name – which goes over the whole path only while the
        // path still needs it; the feed's at 128 KB, where a round too many over the whole would show.
        // What counts is the time this process has the CPU (getrusage()), not the clock's: while another process
        // has the CPU, the clock runs on. That leaves out neither a CPU slower for a while – on one virtual machine
        // up to 2.6 times as slow as at its quickest, for up to 17 s, and the process stays on it – nor, on a
        // virtual machine without a steal clock, the time its host takes. So a try of 0.3 s or more is made again
        // until one is quicker or the tries have taken 20 s: they wait a slow stretch out, the longest measured
        // with 17 s of tries, and only one of more than 20 s would fail the test. Each try tidies paths a layer
        // longer than the try before, so that none is answered from what an earlier one tidied, and checks the
        // four results. A tidy-up whose every try takes 0.3 s or more fails within 20 s and one try; round by
        // round, the first try takes 25 to 50 s, so it is the only one.
        $cpu = static function (): float {
            $usage = getrusage();

            return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1e6 + $usage['ru_stime.tv_sec'] + $usage['ru_stime.tv_usec'] / 1e6;
        };
        $best = INF;
        $spent = 0.0;
        $tries = 0;

        do {
            $started = $cpu();
            $punctuation = Designs::tidiedPath('/design/beispiel-nichtda/'.str_repeat('!/', 8000 + $tries).'!', 'index.php', false, 'page', 'comment-page');
            $pages = Designs::tidiedPath('/sticker'.str_repeat('/page/2!', 2000 + $tries), 'index.php', false, 'page', 'comment-page');
            $slashes = Designs::tidiedPath('//x'.str_repeat('!/', 8000 + $tries), 'index.php', false, 'page', 'comment-page');
            $feed = Designs::tidiedPath('/design/feed/x'.str_repeat('/page/2!', 16000 + $tries), 'index.php', false, 'page', 'comment-page');
            $seconds = $cpu() - $started;
            $best = min($best, $seconds);
            $spent += $seconds;
            $tries++;

            $this->assertSame('/design/beispiel-nichtda', $punctuation);
            $this->assertSame('/sticker', $pages);
            $this->assertSame('/x', $slashes);
            $this->assertSame('/design/x', $feed);
        } while ($best >= 0.3 && $spent < 20);

        $this->assertLessThan(0.3, $best, "the quickest try of $tries, in seconds of CPU");
    }

    /**
     * What Designs::tidiedPath() gives, done the plain way: every tidy-up of
     * redirect_canonical() over the whole path, round after round, until none
     * changes it – which takes rounds as many as the path has layers.
     */
    private static function roundByRound(string $path, string $index, bool $throughIndex, string $paging, string $commentsPaging): string
    {
        $punctuation = implode('|', array_map(static fn (string $mark): string => preg_quote($mark, '#'), [
            ' ', '%20', '!', '%21', '"', '%22', "'", '%27', '(', '%28', ')', '%29', ',', '%2C', '.', '%2E', ';', '%3B', '{', '%7B', '}', '%7D', '%E2%80%9C', '%E2%80%9D',
        ]));
        $paged = '#/'.preg_quote($paging, '#').'/?[0-9]+?(/+)?$#';
        $feed = '#/(comments/?)?(feed|rss2?|rdf|atom)(/+)?$#';
        $commented = '#/'.preg_quote($commentsPaging, '#').'-[0-9]+?(/+)?$#';

        $path = (string) preg_replace_callback('/%[0-9a-f]{2}/i', static fn (array $octet): string => strtolower($octet[0]), $path);

        do {
            $before = $path;
            $path = (string) preg_replace('#(%c2%a0)+$#', '', $path);

            while (preg_match($paged, $path) === 1 || preg_match($feed, $path) === 1 || preg_match($commented, $path) === 1) {
                $path = (string) preg_replace([$paged, '#/(comments/?)?(feed|rss2?|rdf|atom)(/+|$)#', $commented], '/', $path);
            }

            $path = (string) preg_replace('#/'.preg_quote($index, '#').'/*$#', '/', $path);
            $path = (string) preg_replace('#('.$punctuation.')+$#i', '', $path);

            if (! $throughIndex) {
                $path = str_replace('/'.$index.'/', '/', $path);
            }

            // untrailingslashit()
            $path = rtrim((string) preg_replace('#/+#', '/', $path), '/\\');
        } while ($path !== $before);

        return $path;
    }
}
