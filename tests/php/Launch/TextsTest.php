<?php

namespace Stiqon\Shop\Tests\Launch;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Launch\Texts;

/**
 * How the check before opening tells what still has to be replaced.
 */
final class TextsTest extends TestCase
{
    public function test_a_placeholder_page_is_recognised_as_one(): void
    {
        // As tools/dev/shop-settings.php writes them.
        $this->assertTrue(Texts::isPlaceholder('<!-- wp:paragraph --><p><strong>Platzhalter.</strong> Hier steht vor dem Start des Shops das Impressum – geprüft von einer Anwältin.</p><!-- /wp:paragraph -->'));
        $this->assertTrue(Texts::isPlaceholder(''));
        $this->assertTrue(Texts::isPlaceholder("<!-- wp:paragraph -->\n<p></p>\n<!-- /wp:paragraph -->"));
    }

    public function test_a_real_text_is_not_a_placeholder_even_where_it_says_the_word(): void
    {
        $this->assertFalse(Texts::isPlaceholder('<h2>Impressum</h2><p>Stiqon GmbH, Hauptstraße 5, 10115 Berlin</p>'));
        $this->assertFalse(Texts::isPlaceholder('<p>Angaben gemäß § 5 DDG. Platzhalter. für spätere Ergänzungen</p>'));
    }

    #[DataProvider('examples')]
    public function test_the_examples_of_the_local_setup_are_recognised(string $value): void
    {
        $this->assertTrue(Texts::looksLikeExample($value), $value);
    }

    public static function examples(): array
    {
        return [
            'street' => ['Beispielstraße 1'],
            'city' => ['Beispielstadt'],
            'account' => ['Stiqon (Beispielkonto)'],
            'bank' => ['Beispielbank'],
            'iban of zeros' => ['DE00 0000 0000 0000 0000 00'],
            'bic of placeholders' => ['XXXXDEXX'],
            'shipping' => ['Standardversand (Beispielpreis)'],
            'delivery time' => ['3–5 Werktage (Beispiel)'],
            'mail address of the local sites' => ['admin@example.test'],
            'documentation domain' => ['shop@example.com'],
            'template name' => ['Max Mustermann'],
        ];
    }

    #[DataProvider('realValues')]
    public function test_real_values_are_not_taken_for_examples(string $value): void
    {
        $this->assertFalse(Texts::looksLikeExample($value), $value);
    }

    public static function realValues(): array
    {
        return [
            'street' => ['Hauptstraße 5'],
            'iban' => ['DE89 3704 0044 0532 0130 00'],
            'bic' => ['COBADEFFXXX'],
            'shipping' => ['DHL Paket'],
            'delivery time' => ['3–5 Werktage'],
            'mail address' => ['info@stiqon.com'],
            'nothing' => [''],
        ];
    }

    public function test_the_shop_opens_only_when_every_required_check_is_met(): void
    {
        $met = ['required' => true, 'ok' => true];
        $open = ['required' => true, 'ok' => false];
        $recommendation = ['required' => false, 'ok' => false];

        $this->assertTrue(Texts::canOpen([]));
        $this->assertTrue(Texts::canOpen([$met, $recommendation]));
        $this->assertFalse(Texts::canOpen([$met, $open, $recommendation]));
    }
}
