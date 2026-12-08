<?php

namespace Stiqon\Shop\Tests\Catalog;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Catalog\Gallery;

/**
 * How the home page counts the products of every area at once. Which products
 * an area lists, and under which categories they are filed, needs WordPress
 * (tests/integration/performance.php holds the counts to the areas' pages).
 */
final class GalleryTest extends TestCase
{
    public function test_a_product_counts_once_under_each_category_it_is_filed_under(): void
    {
        $this->assertSame(
            ['runde-sticker' => 1, 'sticker' => 2, 'flyer' => 1],
            Gallery::tally([
                // Filed under a sub-category: it counts there and in the area above it.
                11 => ['runde-sticker', 'sticker'],
                12 => ['sticker'],
                13 => ['flyer'],
            ]),
        );
    }

    public function test_a_product_filed_twice_under_the_same_category_counts_once(): void
    {
        // Filed under "sticker" itself and under one of its sub-categories: "sticker" is reached twice.
        $this->assertSame(['sticker' => 1, 'runde-sticker' => 1], Gallery::tally([11 => ['sticker', 'runde-sticker', 'sticker']]));
    }

    public function test_without_products_there_is_nothing_to_count(): void
    {
        $this->assertSame([], Gallery::tally([]));
        $this->assertSame([], Gallery::tally([11 => []]));
    }
}
