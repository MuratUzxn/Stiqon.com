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
}
