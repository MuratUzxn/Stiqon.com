<?php

namespace Stiqon\Shop\Tests\Catalog;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Catalog\Guess;
use Stiqon\Shop\Catalog\Spec;
use Stiqon\Shop\Mockup\Kind;
use Stiqon\Shop\Mockup\Kinds;
use Stiqon\Shop\Mockup\Uid;

/**
 * Which kind of drawing a product gets, read from its name and its categories.
 * German builds words from words, so the order in Mockup\Kinds decides – these
 * cases hold it in place.
 */
final class KindsTest extends TestCase
{
    public function test_every_kind_listed_has_its_drawing(): void
    {
        $this->assertSame(
            ['sticker', 'calendar', 'folder', 'card', 'leaflet', 'flyer', 'envelope', 'letter', 'notepad', 'brochure', 'standee', 'poster', 'rollup', 'banner', 'box', 'bag', 'shirt', 'tote', 'mug', 'bottle', 'coaster'],
            Kinds::types(),
        );

        foreach (Kinds::types() as $type) {
            $kind = Kinds::of($type);
            $form = $kind::form();

            $this->assertTrue(is_subclass_of($kind, Kind::class), $type);
            $this->assertArrayHasKey($form['key'], $kind::keys(), "{$type}: its form is not one of its keys.");
            // PHP makes the keys "500" and "750" of an array integers; keys() lists them as strings,
            // which stored values are compared with.
            $this->assertSame(array_map('strval', array_keys($form['values'])), $kind::keys()[$form['key']], "{$type}: its form lists other values than its keys.");
            $this->assertSame($kind::motifs(), $kind::keys()['motif'] ?? null, "{$type}: its motifs are not its keys' motifs.");
            if ($type !== 'sticker') {
                $this->assertNotSame('Form', $form['label'], "{$type}: the label \"Form\" belongs to stickers in the administration.");
            }
            $this->assertStringContainsString('data-mockup="'.$type.'"', Kinds::draw($type, []), "{$type} does not draw itself by default.");
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function names(): iterable
    {
        // Every product of the example assortment.
        $assortment = require dirname(__DIR__, 3).'/tools/dev/example-assortment.php';

        foreach ($assortment['products'] as $product) {
            yield $product['name'] => [$product['name'], $product['drawing']['type']];
        }

        // Words that contain other kinds' words.
        yield 'a stand for posters' => ['Plakatständer', 'standee'];
        yield 'a calendar of postcards' => ['Postkartenkalender', 'calendar'];
        yield 'a paper carrier bag' => ['Papiertragetasche', 'bag'];
        yield 'a cotton carrier bag' => ['Baumwolltragetasche', 'tote'];
        yield 'a label for bottles' => ['Flaschenetiketten', 'sticker'];
        yield 'a folded card' => ['Klappkarte, gerillt und gefalzt', 'card'];
        yield 'a folder with a card pocket' => ['Präsentationsmappe mit Visitenkartentasche', 'folder'];
        yield 'a folded flyer' => ['Falzflyer DIN lang', 'leaflet'];
        yield 'a roll-up is no banner' => ['Roll-Up Banner Premium', 'rollup'];
        yield 'a wall planner' => ['Wandplaner', 'calendar'];
        yield 'an envelope' => ['Kuvertierhüllen DIN lang', 'envelope'];
        yield 'a block for notes' => ['Haftnotizen', 'notepad'];
        yield 'a shipping box' => ['Faltschachteln', 'box'];
        yield 'a hoodie' => ['Sweatshirts', 'shirt'];
        yield 'an enamel mug' => ['Emaillebecher', 'mug'];
        yield 'a beer mat' => ['Glasuntersetzer', 'coaster'];
        // Cotton makes shirts as well as bags.
        yield 'a shirt of cotton' => ['T-Shirts aus Baumwolle', 'shirt'];
        yield 'a hoodie of cotton' => ['Baumwoll-Hoodie mit Kängurubeutel', 'shirt'];
        yield 'a bag of cloth' => ['Stofftaschen', 'tote'];
        yield 'a bag of jute' => ['Jutebeutel', 'tote'];
        yield 'a gym bag' => ['Turnbeutel', 'tote'];
        yield 'a gift box' => ['Geschenkboxen', 'box'];
        // Ways of writing a kind that its plain name would miss.
        yield 'a roll-up written apart' => ['Roll Up Display', 'rollup'];
        yield 'a flyer that is folded' => ['Faltflyer DIN lang', 'leaflet'];
        yield 'a flyer that folds open' => ['Klappflyer DIN lang', 'leaflet'];
        yield 'a stand for posters, called so' => ['Posterständer', 'standee'];
        yield 'a paper bag' => ['Papiertaschen', 'bag'];
        yield 'a carrier bag of kraft paper' => ['Kraftpapier-Tragetaschen', 'bag'];
        yield 'a carrier bag of cotton' => ['Baumwoll-Tragetasche', 'tote'];
        yield 'envelopes for shipping' => ['Versandkuverts', 'envelope'];
        yield 'envelopes called covers' => ['Briefhüllen DIN lang', 'envelope'];
        yield 'envelopes with a window' => ['Fensterbriefumschläge', 'envelope'];
        // The first word that names a kind decides: the product, then what comes with it.
        yield 'a brochure with a cover' => ['Broschüre mit Umschlag', 'brochure'];
        yield 'mugs in a gift box' => ['Tassen mit Geschenkbox', 'mug'];
        yield 'beer mats of board' => ['Bierdeckel aus Karton', 'coaster'];
        yield 'posters, not folded' => ['Plakate A1 ungefalzt', 'poster'];
        yield 'envelopes for postcards' => ['Briefumschläge für Postkarten', 'envelope'];
    }

    /**
     * @dataProvider names
     */
    public function test_a_name_says_what_kind_of_product_it_is(string $name, string $type): void
    {
        $this->assertSame($type, Guess::type($name));
    }

    public function test_the_products_own_name_comes_before_its_categories(): void
    {
        // Mugs filed under "Werbeartikel", labels filed under "Sticker" …
        $this->assertSame('mug', Guess::type('Tassen', 'Werbeartikel'));
        $this->assertSame('sticker', Guess::type('Rund, 5 cm', 'Sticker'));
        // … and envelopes filed under "Briefpapier" stay envelopes.
        $this->assertSame('envelope', Guess::type('Briefumschläge DIN lang', 'Briefpapier'));
        // A name that says nothing leaves it to the category.
        $this->assertSame('letter', Guess::type('Geschäftsausstattung', 'Briefpapier'));
        $this->assertNull(Guess::type('Geschenkidee', 'Werbetechnik'));
        // Boxer shorts are no box.
        $this->assertNull(Guess::type('Boxershorts'));
    }

    public function test_options_of_the_example_assortment_change_the_drawing(): void
    {
        $spec = static fn (string $product, string ...$options): array => Spec::resolve(
            ['name' => $product],
            array_map(static fn (string $option): array => ['name' => $option], $options),
        )['spec'];

        $this->assertFalse($spec('Visitenkarten', '300 g Bilderdruck matt')['gloss']);
        $this->assertTrue($spec('Visitenkarten', '300 g Bilderdruck glänzend')['gloss']);
        $this->assertTrue($spec('Faltblatt mit Wickelfalz', '250 g Bilderdruck')['heavy']);
        $this->assertSame('a1', $spec('Plakate', 'DIN A1')['format']);
        $this->assertSame('black', $spec('T-Shirts', 'Schwarz', 'L')['color']);
        $this->assertSame('white', $spec('Versandkartons', 'Weiß')['color']);
        $this->assertSame('kraft', $spec('Papiertragetaschen', 'Braun')['color']);
        $this->assertTrue($spec('Briefumschläge DIN lang', 'mit Fenster')['window']);
        $this->assertFalse($spec('Briefumschläge DIN lang', 'ohne Fenster')['window']);
        $this->assertSame('100x200', $spec('Roll-ups', '100 × 200 cm')['format']);
        $this->assertSame('square', $spec('Bierdeckel', 'Eckig 93 × 93 mm')['shape']);
    }

    public function test_an_option_of_the_example_assortment_that_changes_the_drawing_draws_each_of_its_values(): void
    {
        $assortment = require dirname(__DIR__, 3).'/tools/dev/example-assortment.php';
        $name = static fn (string $attribute, string $term): string => $assortment['attributes'][$attribute][1][$term];
        $read = 0;

        foreach ($assortment['products'] as $product) {
            $type = $product['drawing']['type'];

            foreach ($product['offers'] as $attribute => $terms) {
                $unread = array_values(array_filter($terms, static fn (string $term): bool => Guess::option($type, $name($attribute, $term)) === []));
                $what = "{$product['name']}, {$assortment['attributes'][$attribute][0]}";

                // An option that says nothing in any of its values (a quantity, a size of a shirt) is not drawn.
                if (count($unread) === count($terms)) {
                    continue;
                }

                $read++;
                $this->assertSame([], $unread, "{$what}: only some of its values are read.");

                // Each value with the other options at their first value, as the product opens.
                $drawings = [];

                foreach ($terms as $term) {
                    $options = [];

                    foreach ($product['offers'] as $other => $others) {
                        $options[] = ['name' => $name($other, $other === $attribute ? $term : $others[0])];
                    }

                    $resolved = Spec::resolve(['name' => $product['name'], 'categories' => [$assortment['areas'][$product['area']]], 'stored' => $product['drawing']], $options);
                    Uid::reset();
                    $drawings[$term] = Kinds::draw($resolved['type'], $resolved['spec']);
                }

                $this->assertSame(array_keys($drawings), array_keys(array_unique($drawings)), "{$what}: two of its values are drawn alike.");
            }
        }

        // The roll-up's model, the poster's paper, the sizes of boxes and bags … not just the option a card shows.
        $this->assertGreaterThanOrEqual(44, $read);
    }

    public function test_an_option_that_sets_the_form_is_called_what_the_drawing_calls_the_form(): void
    {
        // The product page and the cart say "Füllmenge: 750 ml" and "Zuschnitt: Rund 107 mm",
        // not "Format: 750 ml": a bottle holds, a beer mat is cut, a box has a size.
        $assortment = require dirname(__DIR__, 3).'/tools/dev/example-assortment.php';
        $checked = 0;

        foreach ($assortment['products'] as $product) {
            $type = $product['drawing']['type'];
            $form = Kinds::of($type)::form();

            foreach ($product['offers'] as $attribute => $terms) {
                [$label, $names] = $assortment['attributes'][$attribute];

                if (array_key_exists($form['key'], Guess::option($type, $names[$terms[0]]))) {
                    $checked++;
                    $this->assertSame($form['label'], $label, "{$product['name']}: \"{$label}\" sets the {$form['key']}.");
                }
            }
        }

        $this->assertGreaterThanOrEqual(12, $checked);
    }
}
