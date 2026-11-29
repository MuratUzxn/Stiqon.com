<?php

namespace Stiqon\Shop\Tests\Search;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Search\Index;

/**
 * What a product and its variants are found by besides their names, as the
 * index hands it on to Search\Entry. Gathering it from the shop needs
 * WordPress (tests/integration/search.php); putting it together does not.
 */
final class IndexTest extends TestCase
{
    /** What else a T-shirt is called, its area and the sentence about it. */
    private const SHIRT = ['T-Shirt Shirt Shirts Textil Textilien Kleidung Hoodie', 'Textilien', 'Gekämmte Baumwolle, bedruckt auf der Brust.'];

    /** What it is sold in. Only the colour shows in the drawing, so there is a variant per colour. */
    private const OPTIONS = [
        'pa_farbe' => ['Schwarz', 'Navy'],
        'pa_textilgroesse' => ['S', 'M', 'L', 'XL', 'XXL'],
        'pa_auflage' => ['10 Stück', '25 Stück'],
    ];

    private const COLOUR = ['key' => 'pa_farbe', 'label' => 'Farbe'];

    public function test_a_product_is_found_by_every_value_it_is_sold_in(): void
    {
        $this->assertSame(
            'T-Shirt Shirt Shirts Textil Textilien Kleidung Hoodie Textilien Gekämmte Baumwolle, bedruckt auf der Brust. Schwarz Navy S M L XL XXL 10 Stück 25 Stück',
            Index::keywords(self::SHIRT, self::OPTIONS, self::COLOUR)['product'],
        );
    }

    public function test_a_variant_is_found_by_the_options_beside_its_own(): void
    {
        // "Schwarz" is found by the label of its option, the sizes and the quantities – not by
        // "Navy": that is another variant, and "navy" does not ask for the black shirt.
        $this->assertSame(
            'Farbe T-Shirt Shirt Shirts Textil Textilien Kleidung Hoodie Textilien Gekämmte Baumwolle, bedruckt auf der Brust. S M L XL XXL 10 Stück 25 Stück',
            Index::keywords(self::SHIRT, self::OPTIONS, self::COLOUR)['variant'],
        );
    }

    public function test_a_product_that_looks_the_same_whatever_is_chosen_is_found_by_its_options_too(): void
    {
        // A desk calendar has no variants; asked for by how many, it is found all the same.
        $this->assertSame('Kalender Planer Kalender 10 Stück 25 Stück', Index::keywords(['Kalender Planer', 'Kalender', ''], ['pa_auflage' => ['10 Stück', '25 Stück']])['product']);
        // Without options, in no area and with nothing said about it, nothing is added.
        $this->assertSame('Kalender Planer', Index::keywords(['Kalender Planer', null, ''], [])['product']);
    }

    /**
     * The shared cases (tests/fixtures/search-cases.json) hold what search
     * finds for a shirt; this holds the shirt there to what the plugin makes
     * of one.
     */
    public function test_the_shirt_of_the_shared_cases_is_found_by_what_the_plugin_gives_it(): void
    {
        $cases = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/fixtures/search-cases.json'), true, 512, JSON_THROW_ON_ERROR);
        $shirt = array_values(array_filter($cases['entries'], static fn (array $entry): bool => $entry['n'] === 'T-Shirts'));
        $keywords = Index::keywords(self::SHIRT, self::OPTIONS, self::COLOUR);

        $this->assertSame(['product', 'variant', 'variant'], array_column($shirt, 'kind'));
        $this->assertSame([$keywords['product'], $keywords['variant'], $keywords['variant']], array_column($shirt, 'keywords'));
    }
}
